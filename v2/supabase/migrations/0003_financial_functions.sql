-- Dayakesht panel v2 — transactional financial functions (plpgsql, SECURITY DEFINER)
-- همه‌ی نوشتن‌های مالی چندمرحله‌ای از این توابع عبور می‌کنند تا اتمیک باشند.

CREATE OR REPLACE FUNCTION next_document_number(p_name varchar, p_year varchar DEFAULT NULL)
RETURNS varchar LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE seq record;
BEGIN
  UPDATE document_sequences SET current_number = current_number + 1
   WHERE name = p_name RETURNING * INTO seq;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'دنباله سند تعریف نشده است: %', p_name;
  END IF;
  RETURN seq.prefix || COALESCE(p_year, to_char(now(), 'YYYY')) || '-' ||
         lpad(seq.current_number::text, seq.padding, '0');
END;
$$;

-- ---------- journal ----------

CREATE OR REPLACE FUNCTION post_journal(
  p_event_key varchar, p_date date, p_description varchar,
  p_source_type varchar, p_source_id bigint,
  p_lines jsonb, p_user_id bigint, p_reversal_of bigint DEFAULT NULL
) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_id bigint; v_number varchar;
  v_debit bigint := 0; v_credit bigint := 0;
  v_line jsonb; v_d bigint; v_c bigint;
  v_account_id bigint; v_desc varchar;
BEGIN
  SELECT id INTO v_id FROM journal_entries WHERE event_key = p_event_key;
  IF FOUND THEN RETURN v_id; END IF;

  IF jsonb_array_length(p_lines) < 2 THEN
    RAISE EXCEPTION 'سند حسابداری باید دست‌کم دو سطر داشته باشد.';
  END IF;

  FOR v_line IN SELECT value FROM jsonb_array_elements(p_lines) AS t(value) LOOP
    v_d := COALESCE((v_line->>'debit')::bigint, 0);
    v_c := COALESCE((v_line->>'credit')::bigint, 0);
    IF v_d < 0 OR v_c < 0 OR (v_d > 0 AND v_c > 0) OR (v_d = 0 AND v_c = 0) THEN
      RAISE EXCEPTION 'سطر سند حسابداری نامعتبر است.';
    END IF;
    IF COALESCE(v_line->>'account_code', '') = '' AND (v_line->>'account_id') IS NULL THEN
      RAISE EXCEPTION 'حساب سطر سند مشخص نشده است.';
    END IF;
    v_debit := v_debit + v_d;
    v_credit := v_credit + v_c;
  END LOOP;
  IF v_debit <= 0 OR v_debit <> v_credit THEN
    RAISE EXCEPTION 'سند حسابداری تراز نیست.';
  END IF;

  v_number := next_document_number('journal', to_char(p_date, 'YYYY'));
  INSERT INTO journal_entries (number, event_key, entry_date, description, source_type, source_id,
                               status, reversal_of, posted_at, created_by, created_at)
  VALUES (v_number, p_event_key, p_date, left(p_description, 500), p_source_type, p_source_id,
          'posted', p_reversal_of, now(), p_user_id, now())
  RETURNING id INTO v_id;

  FOR v_line IN SELECT value FROM jsonb_array_elements(p_lines) AS t(value) LOOP
    v_account_id := COALESCE(
      NULLIF(v_line->>'account_id', '')::bigint,
      (SELECT id FROM accounts WHERE code = v_line->>'account_code' AND is_active)
    );
    IF v_account_id IS NULL THEN
      RAISE EXCEPTION 'حساب سیستمی یافت نشد: %', COALESCE(v_line->>'account_code', '?');
    END IF;
    v_desc := left(COALESCE(v_line->>'description', ''), 255);
    INSERT INTO journal_lines (journal_entry_id, account_id, party_id, debit, credit, description)
    VALUES (v_id, v_account_id, NULLIF(v_line->>'party_id', '')::bigint,
            COALESCE((v_line->>'debit')::bigint, 0),
            COALESCE((v_line->>'credit')::bigint, 0),
            NULLIF(v_desc, ''));
  END LOOP;
  RETURN v_id;
END;
$$;

CREATE OR REPLACE FUNCTION reverse_journal(
  p_entry_id bigint, p_event_key varchar, p_reason varchar, p_date date, p_user_id bigint
) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_id bigint; v_entry record; v_lines jsonb;
BEGIN
  SELECT id INTO v_id FROM journal_entries WHERE event_key = p_event_key;
  IF FOUND THEN RETURN v_id; END IF;

  SELECT * INTO v_entry FROM journal_entries WHERE id = p_entry_id;
  IF NOT FOUND THEN RAISE EXCEPTION 'سند حسابداری یافت نشد.'; END IF;

  SELECT jsonb_agg(jsonb_build_object(
    'account_id', jl.account_id,
    'party_id', jl.party_id,
    'debit', jl.credit,
    'credit', jl.debit,
    'description', 'برگشت: ' || COALESCE(jl.description, '')
  )) INTO v_lines
  FROM journal_lines jl WHERE jl.journal_entry_id = p_entry_id;

  IF v_lines IS NULL THEN RAISE EXCEPTION 'سند حسابداری سطری ندارد.'; END IF;

  v_id := post_journal(p_event_key, p_date, p_reason, v_entry.source_type, v_entry.source_id,
                       v_lines, p_user_id, p_entry_id);
  UPDATE journal_entries SET status = 'reversed' WHERE id = p_entry_id;
  RETURN v_id;
END;
$$;

-- ---------- invoice helpers ----------

CREATE OR REPLACE FUNCTION invoice_amounts(p_invoice_id bigint)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_inv record; v_allocated bigint := 0; v_credited bigint := 0; v_due bigint;
BEGIN
  SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id;
  IF NOT FOUND THEN RAISE EXCEPTION 'فاکتور یافت نشد.'; END IF;
  SELECT COALESCE(sum(pa.amount), 0) INTO v_allocated
  FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
  WHERE pa.invoice_id = p_invoice_id AND p.status = 'posted';
  SELECT COALESCE(sum(amount), 0) INTO v_credited
  FROM credit_notes WHERE invoice_id = p_invoice_id;
  v_due := greatest(0, v_inv.grand_total - v_allocated - v_credited);
  RETURN jsonb_build_object(
    'grand', v_inv.grand_total, 'allocated', v_allocated,
    'credited', v_credited, 'due', v_due, 'status', v_inv.status
  );
END;
$$;

CREATE OR REPLACE FUNCTION refresh_invoice_status(p_invoice_id bigint, p_user_id bigint)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_inv record; v_allocated bigint := 0; v_credited bigint := 0;
  v_due bigint; v_status varchar;
BEGIN
  SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id FOR UPDATE;
  IF NOT FOUND OR v_inv.status IN ('draft', 'cancelled') THEN RETURN; END IF;

  SELECT COALESCE(sum(pa.amount), 0) INTO v_allocated
  FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
  WHERE pa.invoice_id = p_invoice_id AND p.status = 'posted';
  SELECT COALESCE(sum(amount), 0) INTO v_credited
  FROM credit_notes WHERE invoice_id = p_invoice_id;
  v_due := greatest(0, v_inv.grand_total - v_allocated - v_credited);

  IF v_due = 0 THEN v_status := 'paid';
  ELSIF v_allocated > 0 OR v_credited > 0 THEN v_status := 'partial';
  ELSE v_status := 'issued'; END IF;

  IF v_status <> v_inv.status THEN
    UPDATE invoices SET status = v_status, updated_at = now() WHERE id = p_invoice_id;
    INSERT INTO invoice_status_history (invoice_id, from_status, to_status, description, created_by, created_at)
    VALUES (p_invoice_id, v_inv.status, v_status, 'به‌روزرسانی خودکار وضعیت تسویه', p_user_id, now());
  END IF;
END;
$$;

-- ---------- invoices ----------

CREATE OR REPLACE FUNCTION create_invoice_draft(
  p_party_id bigint, p_channel varchar, p_partner_id bigint,
  p_issue_date date, p_due_date date, p_notes varchar,
  p_user_id bigint, p_discount bigint, p_shipping bigint, p_other bigint,
  p_items jsonb
) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_id bigint; v_subtotal bigint := 0; v_cost bigint := 0; v_grand bigint;
  v_item jsonb; v_qty numeric; v_price bigint; v_disc bigint; v_gross bigint;
BEGIN
  IF NOT EXISTS (SELECT 1 FROM parties WHERE id = p_party_id AND is_active) THEN
    RAISE EXCEPTION 'مشتری معتبر نیست.';
  END IF;
  IF p_partner_id IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM party_roles WHERE party_id = p_partner_id AND role_code = 'sales_partner'
  ) THEN
    RAISE EXCEPTION 'همکار فروش انتخاب‌شده نقش همکار پورسانتی ندارد.';
  END IF;
  IF p_items IS NULL OR jsonb_array_length(p_items) < 1 THEN
    RAISE EXCEPTION 'حداقل یک قلم فاکتور وارد کنید.';
  END IF;
  IF p_discount < 0 OR p_shipping < 0 OR p_other < 0 THEN
    RAISE EXCEPTION 'تخفیف یا هزینه فاکتور نامعتبر است.';
  END IF;

  FOR v_item IN SELECT value FROM jsonb_array_elements(p_items) AS t(value) LOOP
    v_qty := (v_item->>'quantity')::numeric;
    v_price := COALESCE((v_item->>'unit_price')::bigint, 0);
    v_disc := COALESCE((v_item->>'discount')::bigint, 0);
    IF v_qty IS NULL OR v_qty <= 0 THEN
      RAISE EXCEPTION 'تعداد اقلام فاکتور باید بیشتر از صفر باشد.';
    END IF;
    v_gross := round(v_qty * v_price)::bigint;
    IF v_disc < 0 OR v_disc > v_gross THEN
      RAISE EXCEPTION 'تخفیف ردیف فاکتور نامعتبر است.';
    END IF;
    IF COALESCE(v_item->>'title', '') = '' AND COALESCE(v_item->>'variant_id', '') = '' THEN
      RAISE EXCEPTION 'عنوان قلم فاکتور مشخص نیست.';
    END IF;
    v_subtotal := v_subtotal + (v_gross - v_disc);
    v_cost := v_cost + round(v_qty * COALESCE((v_item->>'cost_price')::bigint, 0))::bigint;
  END LOOP;

  IF p_discount > v_subtotal THEN RAISE EXCEPTION 'تخفیف فاکتور نامعتبر است.'; END IF;
  v_grand := v_subtotal - p_discount + p_shipping + p_other;
  IF v_grand <= 0 THEN RAISE EXCEPTION 'مبلغ نهایی فاکتور باید بیشتر از صفر باشد.'; END IF;

  INSERT INTO invoices (number, party_id, channel, partner_id, status, issue_date, due_date,
                        subtotal, discount_total, shipping_cost, other_cost, grand_total, cost_total,
                        notes, created_by, created_at)
  VALUES (NULL, p_party_id, p_channel, p_partner_id, 'draft', p_issue_date, p_due_date,
          v_subtotal, p_discount, p_shipping, p_other, v_grand, v_cost,
          NULLIF(p_notes, ''), p_user_id, now())
  RETURNING id INTO v_id;

  INSERT INTO invoice_items (invoice_id, variant_id, title, quantity, unit_title,
                             unit_price, cost_price, discount, line_total, sort_order)
  SELECT v_id,
         NULLIF(i->>'variant_id', '')::bigint,
         left(i->>'title', 255),
         (i->>'quantity')::numeric,
         left(COALESCE(i->>'unit_title', ''), 80),
         (i->>'unit_price')::bigint,
         COALESCE((i->>'cost_price')::bigint, 0),
         COALESCE((i->>'discount')::bigint, 0),
         round((i->>'quantity')::numeric * (i->>'unit_price')::bigint)::bigint
           - COALESCE((i->>'discount')::bigint, 0),
         ord
  FROM jsonb_array_elements(p_items) WITH ORDINALITY AS t(i, ord);

  INSERT INTO invoice_status_history (invoice_id, from_status, to_status, description, created_by, created_at)
  VALUES (v_id, NULL, 'draft', 'ایجاد پیش‌نویس', p_user_id, now());
  RETURN v_id;
END;
$$;

CREATE OR REPLACE FUNCTION update_invoice_draft(
  p_invoice_id bigint, p_party_id bigint, p_channel varchar, p_partner_id bigint,
  p_issue_date date, p_due_date date, p_notes varchar,
  p_user_id bigint, p_discount bigint, p_shipping bigint, p_other bigint,
  p_items jsonb
) RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_inv record; v_subtotal bigint := 0; v_cost bigint := 0; v_grand bigint;
  v_item jsonb; v_qty numeric; v_price bigint; v_disc bigint; v_gross bigint;
BEGIN
  SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id FOR UPDATE;
  IF NOT FOUND OR v_inv.status <> 'draft' THEN
    RAISE EXCEPTION 'فقط پیش‌نویس فاکتور قابل ویرایش است.';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM parties WHERE id = p_party_id AND is_active) THEN
    RAISE EXCEPTION 'مشتری معتبر نیست.';
  END IF;
  IF p_partner_id IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM party_roles WHERE party_id = p_partner_id AND role_code = 'sales_partner'
  ) THEN
    RAISE EXCEPTION 'همکار فروش انتخاب‌شده نقش همکار پورسانتی ندارد.';
  END IF;
  IF p_items IS NULL OR jsonb_array_length(p_items) < 1 THEN
    RAISE EXCEPTION 'حداقل یک قلم فاکتور وارد کنید.';
  END IF;

  FOR v_item IN SELECT value FROM jsonb_array_elements(p_items) AS t(value) LOOP
    v_qty := (v_item->>'quantity')::numeric;
    v_price := COALESCE((v_item->>'unit_price')::bigint, 0);
    v_disc := COALESCE((v_item->>'discount')::bigint, 0);
    IF v_qty IS NULL OR v_qty <= 0 THEN
      RAISE EXCEPTION 'تعداد اقلام فاکتور باید بیشتر از صفر باشد.';
    END IF;
    v_gross := round(v_qty * v_price)::bigint;
    IF v_disc < 0 OR v_disc > v_gross THEN
      RAISE EXCEPTION 'تخفیف ردیف فاکتور نامعتبر است.';
    END IF;
    v_subtotal := v_subtotal + (v_gross - v_disc);
    v_cost := v_cost + round(v_qty * COALESCE((v_item->>'cost_price')::bigint, 0))::bigint;
  END LOOP;
  IF p_discount < 0 OR p_discount > v_subtotal THEN RAISE EXCEPTION 'تخفیف فاکتور نامعتبر است.'; END IF;
  IF p_shipping < 0 OR p_other < 0 THEN RAISE EXCEPTION 'هزینه فاکتور نمی‌تواند منفی باشد.'; END IF;
  v_grand := v_subtotal - p_discount + p_shipping + p_other;
  IF v_grand <= 0 THEN RAISE EXCEPTION 'مبلغ نهایی فاکتور باید بیشتر از صفر باشد.'; END IF;

  UPDATE invoices SET
    party_id = p_party_id, channel = p_channel, partner_id = p_partner_id,
    issue_date = p_issue_date, due_date = p_due_date, notes = NULLIF(p_notes, ''),
    subtotal = v_subtotal, discount_total = p_discount, shipping_cost = p_shipping,
    other_cost = p_other, grand_total = v_grand, cost_total = v_cost,
    updated_at = now(), version = version + 1
  WHERE id = p_invoice_id;

  DELETE FROM invoice_items WHERE invoice_id = p_invoice_id;
  INSERT INTO invoice_items (invoice_id, variant_id, title, quantity, unit_title,
                             unit_price, cost_price, discount, line_total, sort_order)
  SELECT p_invoice_id,
         NULLIF(i->>'variant_id', '')::bigint,
         left(i->>'title', 255),
         (i->>'quantity')::numeric,
         left(COALESCE(i->>'unit_title', ''), 80),
         (i->>'unit_price')::bigint,
         COALESCE((i->>'cost_price')::bigint, 0),
         COALESCE((i->>'discount')::bigint, 0),
         round((i->>'quantity')::numeric * (i->>'unit_price')::bigint)::bigint
           - COALESCE((i->>'discount')::bigint, 0),
         ord
  FROM jsonb_array_elements(p_items) WITH ORDINALITY AS t(i, ord);

  INSERT INTO invoice_status_history (invoice_id, from_status, to_status, description, created_by, created_at)
  VALUES (p_invoice_id, 'draft', 'draft', 'ویرایش پیش‌نویس', p_user_id, now());
END;
$$;

CREATE OR REPLACE FUNCTION issue_invoice(p_invoice_id bigint, p_user_id bigint)
RETURNS varchar LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_inv record; v_number varchar; v_jid bigint;
  v_subtotal bigint := 0; v_cost bigint := 0; v_grand bigint; v_net bigint;
  v_lines jsonb := '[]'::jsonb;
BEGIN
  SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id FOR UPDATE;
  IF NOT FOUND THEN RAISE EXCEPTION 'فاکتور یافت نشد.'; END IF;
  IF v_inv.status <> 'draft' THEN RAISE EXCEPTION 'فقط پیش‌نویس قابل صدور است.'; END IF;
  IF NOT EXISTS (SELECT 1 FROM invoice_items WHERE invoice_id = p_invoice_id) THEN
    RAISE EXCEPTION 'فاکتور بدون قلم کالا قابل صدور نیست.';
  END IF;
  IF v_inv.issue_date IS NULL THEN
    UPDATE invoices SET issue_date = CURRENT_DATE WHERE id = p_invoice_id;
    SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id;
  END IF;

  -- به‌روزرسانی بهای تمام‌شده لحظه صدور + محاسبه مجدد جمع‌ها (پورت calculate)
  UPDATE invoice_items ii SET
    cost_price = CASE WHEN ii.variant_id IS NULL THEN ii.cost_price ELSE COALESCE(
      (SELECT h.cost FROM product_cost_history h
        WHERE h.variant_id = ii.variant_id AND h.effective_on <= v_inv.issue_date
        ORDER BY h.effective_on DESC, h.id DESC LIMIT 1), 0) END,
    line_total = round(ii.quantity * ii.unit_price)::bigint - ii.discount
  WHERE ii.invoice_id = p_invoice_id;

  SELECT COALESCE(sum(line_total), 0), COALESCE(sum(round(quantity * cost_price)::bigint), 0)
    INTO v_subtotal, v_cost
  FROM invoice_items WHERE invoice_id = p_invoice_id;

  IF v_inv.discount_total < 0 OR v_inv.discount_total > v_subtotal THEN
    RAISE EXCEPTION 'تخفیف فاکتور نامعتبر است.';
  END IF;
  IF v_inv.shipping_cost < 0 OR v_inv.other_cost < 0 THEN
    RAISE EXCEPTION 'هزینه فاکتور نمی‌تواند منفی باشد.';
  END IF;
  v_grand := v_subtotal - v_inv.discount_total + v_inv.shipping_cost + v_inv.other_cost;
  IF v_grand <= 0 THEN RAISE EXCEPTION 'مبلغ نهایی فاکتور باید بیشتر از صفر باشد.'; END IF;

  v_number := next_document_number('invoice', to_char(v_inv.issue_date, 'YYYY'));
  v_net := v_subtotal - v_inv.discount_total;

  v_lines := v_lines || jsonb_build_array(jsonb_build_object(
    'account_code', '1201', 'party_id', v_inv.party_id, 'debit', v_grand, 'credit', 0,
    'description', 'فروش ' || v_number));
  IF v_net > 0 THEN
    v_lines := v_lines || jsonb_build_array(jsonb_build_object(
      'account_code', '4101', 'debit', 0, 'credit', v_net, 'description', 'درآمد فروش ' || v_number));
  END IF;
  IF v_inv.shipping_cost + v_inv.other_cost > 0 THEN
    v_lines := v_lines || jsonb_build_array(jsonb_build_object(
      'account_code', '4102', 'debit', 0, 'credit', v_inv.shipping_cost + v_inv.other_cost,
      'description', 'حمل و سایر درآمد ' || v_number));
  END IF;

  v_jid := post_journal('invoice:' || p_invoice_id || ':issue', v_inv.issue_date,
                        'صدور فاکتور ' || v_number, 'invoice', p_invoice_id, v_lines, p_user_id);

  UPDATE invoices SET
    number = v_number, status = 'issued', issue_date = v_inv.issue_date,
    subtotal = v_subtotal, grand_total = v_grand, cost_total = v_cost,
    journal_entry_id = v_jid, issued_at = now(), updated_at = now()
  WHERE id = p_invoice_id;

  INSERT INTO invoice_status_history (invoice_id, from_status, to_status, description, created_by, created_at)
  VALUES (p_invoice_id, 'draft', 'issued', 'صدور قطعی فاکتور', p_user_id, now());

  RETURN v_number;
END;
$$;

CREATE OR REPLACE FUNCTION cancel_invoice(p_invoice_id bigint, p_reason varchar, p_user_id bigint)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_inv record; v_allocated bigint := 0; v_credited bigint := 0;
BEGIN
  SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id FOR UPDATE;
  IF NOT FOUND OR v_inv.status NOT IN ('issued', 'partial', 'paid') THEN
    RAISE EXCEPTION 'این فاکتور قابل لغو نیست.';
  END IF;
  SELECT COALESCE(sum(pa.amount), 0) INTO v_allocated
  FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
  WHERE pa.invoice_id = p_invoice_id AND p.status = 'posted';
  IF v_allocated > 0 THEN
    RAISE EXCEPTION 'فاکتور دارای دریافت است؛ ابتدا دریافت‌ها را با سند اصلاحی برگردانید.';
  END IF;
  SELECT COALESCE(sum(amount), 0) INTO v_credited
  FROM credit_notes WHERE invoice_id = p_invoice_id;
  IF v_credited > 0 THEN
    RAISE EXCEPTION 'برای فاکتور سند اعتباری ثبت شده است؛ لغو مستقیم ممکن نیست.';
  END IF;

  IF v_inv.journal_entry_id IS NOT NULL THEN
    PERFORM reverse_journal(v_inv.journal_entry_id, 'invoice:' || p_invoice_id || ':cancel',
      'لغو فاکتور ' || COALESCE(v_inv.number, p_invoice_id::text) || ' — ' || left(p_reason, 400),
      CURRENT_DATE, p_user_id);
  END IF;

  UPDATE invoices SET status = 'cancelled', cancelled_at = now(),
                      cancel_reason = left(p_reason, 500), updated_at = now()
  WHERE id = p_invoice_id;
  INSERT INTO invoice_status_history (invoice_id, from_status, to_status, description, created_by, created_at)
  VALUES (p_invoice_id, v_inv.status, 'cancelled', left(p_reason, 500), p_user_id, now());
END;
$$;

-- ---------- payments ----------

CREATE OR REPLACE FUNCTION create_payment(
  p_type varchar, p_party_id bigint, p_amount bigint, p_method varchar,
  p_payment_date timestamptz, p_year varchar, p_tracking varchar, p_notes varchar,
  p_duplicate_hash varchar, p_user_id bigint,
  p_allocations jsonb DEFAULT '[]'::jsonb
) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_id bigint; v_number varchar; v_treasury bigint;
  v_alloc_total bigint := 0; v_a jsonb; v_inv record; v_due bigint;
  v_allocated bigint; v_credited bigint;
BEGIN
  IF p_amount IS NULL OR p_amount <= 0 THEN RAISE EXCEPTION 'مبلغ باید بیشتر از صفر باشد.'; END IF;
  IF p_type NOT IN ('receipt', 'payment') THEN RAISE EXCEPTION 'نوع تراکنش نامعتبر است.'; END IF;
  IF NOT EXISTS (SELECT 1 FROM parties WHERE id = p_party_id AND is_active) THEN
    RAISE EXCEPTION 'طرف حساب معتبر نیست.';
  END IF;

  FOR v_a IN SELECT value FROM jsonb_array_elements(COALESCE(p_allocations, '[]'::jsonb)) AS t(value) LOOP
    IF COALESCE((v_a->>'amount')::bigint, 0) > 0 THEN
      v_alloc_total := v_alloc_total + (v_a->>'amount')::bigint;
    END IF;
  END LOOP;
  IF v_alloc_total > p_amount THEN
    RAISE EXCEPTION 'جمع تخصیص‌ها از مبلغ دریافت بیشتر است.';
  END IF;

  FOR v_a IN SELECT value FROM jsonb_array_elements(COALESCE(p_allocations, '[]'::jsonb)) AS t(value) LOOP
    IF COALESCE((v_a->>'amount')::bigint, 0) <= 0 THEN CONTINUE; END IF;
    SELECT * INTO v_inv FROM invoices WHERE id = (v_a->>'invoice_id')::bigint;
    IF NOT FOUND OR v_inv.party_id <> p_party_id THEN
      RAISE EXCEPTION 'فاکتور تخصیص‌یافته متعلق به این شخص نیست.';
    END IF;
    IF v_inv.status IN ('draft', 'cancelled') THEN
      RAISE EXCEPTION 'فاکتور پیش‌نویس یا لغوشده قابل تخصیص نیست.';
    END IF;
    SELECT COALESCE(sum(pa.amount), 0) INTO v_allocated
    FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
    WHERE pa.invoice_id = v_inv.id AND p.status = 'posted';
    SELECT COALESCE(sum(amount), 0) INTO v_credited
    FROM credit_notes WHERE invoice_id = v_inv.id;
    v_due := greatest(0, v_inv.grand_total - v_allocated - v_credited);
    IF (v_a->>'amount')::bigint > v_due THEN
      RAISE EXCEPTION 'تخصیص بیشتر از مانده فاکتور % است.',
        COALESCE(v_inv.number, v_inv.id::text);
    END IF;
  END LOOP;

  IF p_duplicate_hash IS NOT NULL AND EXISTS (
    SELECT 1 FROM payments WHERE duplicate_hash = p_duplicate_hash
  ) THEN
    RAISE EXCEPTION 'تراکنشی با همین شماره پیگیری قبلاً ثبت شده است.';
  END IF;

  v_number := next_document_number('payment', p_year);
  SELECT id INTO v_treasury FROM accounts WHERE code = CASE
    WHEN p_method = 'cheque' THEN (CASE WHEN p_type = 'receipt' THEN '1202' ELSE '2102' END)
    WHEN p_method = 'cash' THEN '1101' ELSE '1102' END;
  IF v_treasury IS NULL THEN RAISE EXCEPTION 'حساب تنخواه/بانک یافت نشد.'; END IF;

  INSERT INTO payments (number, type, party_id, amount, method, treasury_account_id, payment_date,
                        tracking_number, duplicate_hash, status, notes, created_by, created_at)
  VALUES (v_number, p_type, p_party_id, p_amount, p_method, v_treasury, p_payment_date,
          NULLIF(p_tracking, ''), p_duplicate_hash, 'draft', NULLIF(p_notes, ''), p_user_id, now())
  RETURNING id INTO v_id;

  INSERT INTO payment_allocations (payment_id, invoice_id, amount, created_at)
  SELECT v_id, (el->>'invoice_id')::bigint, (el->>'amount')::bigint, now()
  FROM jsonb_array_elements(COALESCE(p_allocations, '[]'::jsonb)) AS t(el)
  WHERE COALESCE((el->>'amount')::bigint, 0) > 0
  ON CONFLICT (payment_id, invoice_id) DO NOTHING;

  RETURN v_id;
END;
$$;

CREATE OR REPLACE FUNCTION post_payment(p_payment_id bigint, p_user_id bigint)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_pay record; v_allocs jsonb; v_alloc_total bigint := 0;
  v_date date; v_is_cheque boolean; v_cash varchar;
  v_lines jsonb := '[]'::jsonb; v_jid bigint; v_a jsonb;
  v_inv record; v_allocated bigint; v_credited bigint; v_due bigint;
  v_advance bigint; v_check_id bigint; v_invoice_id bigint;
BEGIN
  SELECT * INTO v_pay FROM payments WHERE id = p_payment_id FOR UPDATE;
  IF NOT FOUND OR v_pay.status <> 'draft' THEN
    RAISE EXCEPTION 'این تراکنش قبلاً قطعی شده یا قابل ثبت نیست.';
  END IF;

  SELECT COALESCE(jsonb_agg(jsonb_build_object('invoice_id', pa.invoice_id, 'amount', pa.amount)), '[]'::jsonb)
    INTO v_allocs
  FROM payment_allocations pa WHERE pa.payment_id = p_payment_id;
  SELECT COALESCE(sum((el->>'amount')::bigint), 0) INTO v_alloc_total
  FROM jsonb_array_elements(v_allocs) AS t(el);

  IF v_alloc_total > v_pay.amount THEN
    RAISE EXCEPTION 'جمع تخصیص‌ها از مبلغ تراکنش بیشتر است.';
  END IF;
  IF v_pay.type = 'payment' AND v_alloc_total > 0 THEN
    RAISE EXCEPTION 'تخصیص فاکتور فروش برای پرداخت به اشخاص مجاز نیست.';
  END IF;

  v_date := (v_pay.payment_date AT TIME ZONE 'Asia/Tehran')::date;
  v_is_cheque := v_pay.method = 'cheque';
  v_cash := CASE WHEN v_pay.method = 'cash' THEN '1101' ELSE '1102' END;

  IF v_pay.type = 'receipt' THEN
    v_lines := v_lines || jsonb_build_array(jsonb_build_object(
      'account_code', CASE WHEN v_is_cheque THEN '1202' ELSE v_cash END,
      'party_id', v_pay.party_id, 'debit', v_pay.amount, 'credit', 0,
      'description', CASE WHEN v_is_cheque THEN 'دریافت چک' ELSE 'دریافت وجه' END));

    FOR v_a IN SELECT value FROM jsonb_array_elements(v_allocs) AS t(value) LOOP
      SELECT * INTO v_inv FROM invoices WHERE id = (v_a->>'invoice_id')::bigint FOR UPDATE;
      IF NOT FOUND OR v_inv.party_id <> v_pay.party_id THEN
        RAISE EXCEPTION 'طرف حساب فاکتور و دریافت باید یکسان باشد.';
      END IF;
      IF v_inv.status IN ('draft', 'cancelled') THEN
        RAISE EXCEPTION 'دریافت را نمی‌توان به فاکتور پیش‌نویس یا لغوشده تخصیص داد.';
      END IF;
      SELECT COALESCE(sum(pa.amount), 0) INTO v_allocated
      FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
      WHERE pa.invoice_id = v_inv.id AND p.status = 'posted' AND p.id <> v_pay.id;
      SELECT COALESCE(sum(amount), 0) INTO v_credited
      FROM credit_notes WHERE invoice_id = v_inv.id;
      v_due := greatest(0, v_inv.grand_total - v_allocated - v_credited);
      IF (v_a->>'amount')::bigint > v_due THEN
        RAISE EXCEPTION 'تخصیص بیشتر از مانده فاکتور % است.',
          COALESCE(v_inv.number, v_inv.id::text);
      END IF;
      v_lines := v_lines || jsonb_build_array(jsonb_build_object(
        'account_code', '1201', 'party_id', v_pay.party_id, 'debit', 0,
        'credit', (v_a->>'amount')::bigint,
        'description', 'تسویه فاکتور ' || COALESCE(v_inv.number, v_inv.id::text)));
    END LOOP;

    v_advance := v_pay.amount - v_alloc_total;
    IF v_advance > 0 THEN
      v_lines := v_lines || jsonb_build_array(jsonb_build_object(
        'account_code', '2103', 'party_id', v_pay.party_id, 'debit', 0, 'credit', v_advance,
        'description', 'پیش‌دریافت / مبلغ تخصیص‌نیافته'));
    END IF;
  ELSE
    v_lines := jsonb_build_array(
      jsonb_build_object('account_code', '2101', 'party_id', v_pay.party_id,
        'debit', v_pay.amount, 'credit', 0, 'description', 'تسویه حساب پرداختنی'),
      jsonb_build_object('account_code', CASE WHEN v_is_cheque THEN '2102' ELSE v_cash END,
        'party_id', CASE WHEN v_is_cheque THEN v_pay.party_id ELSE NULL END,
        'debit', 0, 'credit', v_pay.amount,
        'description', CASE WHEN v_is_cheque THEN 'صدور چک پرداختی' ELSE 'پرداخت وجه' END));
  END IF;

  v_jid := post_journal('payment:' || p_payment_id || ':post', v_date,
    (CASE WHEN v_pay.type = 'receipt' THEN 'دریافت ' ELSE 'پرداخت ' END) || v_pay.number,
    'payment', p_payment_id, v_lines, p_user_id);

  UPDATE payments SET status = 'posted', journal_entry_id = v_jid,
                      posted_at = now(), updated_at = now()
  WHERE id = p_payment_id;

  IF v_is_cheque THEN
    SELECT invoice_id INTO v_invoice_id
    FROM payment_allocations WHERE payment_id = p_payment_id ORDER BY id LIMIT 1;
    INSERT INTO checks (type, number, amount, issue_date, due_date, party_id, invoice_id,
                        payment_id, status, notes, created_by, created_at)
    VALUES (CASE WHEN v_pay.type = 'receipt' THEN 'received' ELSE 'paid' END,
            'PAY-' || v_pay.number, v_pay.amount, v_date, v_date, v_pay.party_id, v_invoice_id,
            p_payment_id, 'registered', v_pay.notes, p_user_id, now())
    RETURNING id INTO v_check_id;
    INSERT INTO check_events (check_id, from_status, to_status, event_date, description,
                              journal_entry_id, created_by, created_at)
    VALUES (v_check_id, NULL, 'registered', now(),
            'ثبت چک از تراکنش ' || v_pay.number, v_jid, p_user_id, now());
  END IF;

  FOR v_invoice_id IN SELECT DISTINCT invoice_id FROM payment_allocations WHERE payment_id = p_payment_id LOOP
    PERFORM refresh_invoice_status(v_invoice_id, p_user_id);
  END LOOP;
END;
$$;

-- ---------- read aggregates ----------

CREATE OR REPLACE FUNCTION party_balance(p_party_id bigint, p_account_code varchar DEFAULT '1201')
RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_result bigint;
BEGIN
  SELECT COALESCE(sum(jl.debit - jl.credit), 0)::bigint INTO v_result
  FROM journal_lines jl
  JOIN journal_entries je ON je.id = jl.journal_entry_id
  JOIN accounts a ON a.id = jl.account_id
  WHERE jl.party_id = p_party_id AND a.code = p_account_code
    AND je.status IN ('posted', 'reversed');
  RETURN v_result;
END;
$$;

CREATE OR REPLACE FUNCTION total_receivable()
RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_result bigint;
BEGIN
  SELECT COALESCE(sum(
    greatest(0, i.grand_total
      - COALESCE((SELECT sum(pa.amount) FROM payment_allocations pa
                   JOIN payments p ON p.id = pa.payment_id
                   WHERE pa.invoice_id = i.id AND p.status = 'posted'), 0)
      - COALESCE((SELECT sum(cn.amount) FROM credit_notes cn WHERE cn.invoice_id = i.id), 0))
  ), 0)::bigint INTO v_result
  FROM invoices i WHERE i.status IN ('issued', 'partial');
  RETURN v_result;
END;
$$;

CREATE OR REPLACE FUNCTION trial_balance(p_from date, p_to date)
RETURNS TABLE (account_code varchar, account_name varchar, account_type varchar,
               total_debit bigint, total_credit bigint)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  RETURN QUERY
  SELECT a.code, a.name, a.type,
         COALESCE(sum(jl.debit) FILTER (WHERE je.id IS NOT NULL), 0)::bigint,
         COALESCE(sum(jl.credit) FILTER (WHERE je.id IS NOT NULL), 0)::bigint
  FROM accounts a
  LEFT JOIN journal_lines jl ON jl.account_id = a.id
  LEFT JOIN journal_entries je ON je.id = jl.journal_entry_id
       AND je.status IN ('posted', 'reversed')
       AND je.entry_date >= p_from AND je.entry_date <= p_to
  GROUP BY a.id, a.code, a.name, a.type
  ORDER BY a.code;
END;
$$;

CREATE OR REPLACE FUNCTION dashboard_stats()
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_result jsonb; v_cash bigint := 0;
BEGIN
  SELECT COALESCE(sum(jl.debit - jl.credit), 0)::bigint INTO v_cash
  FROM journal_lines jl
  JOIN journal_entries je ON je.id = jl.journal_entry_id
  JOIN accounts a ON a.id = jl.account_id
  WHERE a.code IN ('1101', '1102') AND je.status IN ('posted', 'reversed');

  SELECT jsonb_build_object(
    'parties', (SELECT count(*) FROM parties WHERE is_active),
    'products', (SELECT count(*) FROM products WHERE is_active),
    'invoices_draft', (SELECT count(*) FROM invoices WHERE status = 'draft'),
    'invoices_open', (SELECT count(*) FROM invoices WHERE status IN ('issued', 'partial')),
    'receivable', total_receivable(),
    'cash', v_cash,
    'month_sales', COALESCE((SELECT sum(grand_total) FROM invoices
      WHERE status IN ('issued', 'partial', 'paid')
        AND issue_date >= date_trunc('month', CURRENT_DATE)::date
        AND issue_date < (date_trunc('month', CURRENT_DATE) + interval '1 month')::date), 0),
    'checks_pending', (SELECT count(*) FROM checks WHERE status IN ('registered', 'pending'))
  ) INTO v_result;
  RETURN v_result;
END;
$$;

