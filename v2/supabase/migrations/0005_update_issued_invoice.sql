-- ویرایش فاکتور صادرشده/تسویه‌شده (issued / partial / paid)
--
-- اصل حسابداری: سند نهایی‌شده هرگز بی‌صدا بازنویسی نمی‌شود.
-- هر ویرایش = ① معکوس‌کردن سند حسابداری قبلی (reverse_journal)
--              ② ثبت سند جدید با مبالغ تازه (post_journal با event_key یکتا)
--              ③ ردیف در invoice_status_history
-- دریافت‌ها و اسناد اعتباری ثبت‌شده حفظ می‌شوند؛ مبلغ جدید نمی‌تواند
-- از مجموع آن‌ها کمتر باشد. وضعیت با refresh_invoice_status تازه می‌شود.
--
-- برای پیش‌نویس از update_invoice_draft استفاده می‌شود؛ این تابع فقط
-- فاکتورهای صادرشده را می‌پذیرد.

CREATE OR REPLACE FUNCTION update_issued_invoice(
  p_invoice_id bigint, p_party_id bigint, p_channel varchar, p_partner_id bigint,
  p_issue_date date, p_due_date date, p_notes varchar,
  p_user_id bigint, p_discount bigint, p_shipping bigint, p_other bigint,
  p_items jsonb
) RETURNS varchar LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_inv record; v_subtotal bigint := 0; v_cost bigint := 0; v_grand bigint;
  v_item jsonb; v_qty numeric; v_price bigint; v_disc bigint; v_gross bigint;
  v_eff_date date; v_rev integer; v_allocated bigint := 0; v_credited bigint := 0;
  v_jid bigint; v_new_jid bigint; v_net bigint; v_lines jsonb := '[]'::jsonb;
  v_number varchar;
BEGIN
  SELECT * INTO v_inv FROM invoices WHERE id = p_invoice_id FOR UPDATE;
  IF NOT FOUND OR v_inv.status NOT IN ('issued', 'partial', 'paid') THEN
    RAISE EXCEPTION 'فقط فاکتور صادرشده قابل ویرایش است.';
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

  v_eff_date := COALESCE(p_issue_date, v_inv.issue_date, CURRENT_DATE);
  v_number := COALESCE(v_inv.number, 'INV-' || p_invoice_id::text);

  -- اعتبارسنجی اقلام (پورت update_invoice_draft)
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
  END LOOP;
  IF p_discount < 0 OR p_discount > v_subtotal THEN
    RAISE EXCEPTION 'تخفیف فاکتور نامعتبر است.';
  END IF;
  IF p_shipping < 0 OR p_other < 0 THEN
    RAISE EXCEPTION 'هزینه فاکتور نمی‌تواند منفی باشد.';
  END IF;
  v_grand := v_subtotal - p_discount + p_shipping + p_other;
  IF v_grand <= 0 THEN
    RAISE EXCEPTION 'مبلغ نهایی فاکتور باید بیشتر از صفر باشد.';
  END IF;

  -- محافظ دریافت‌ها و اسناد اعتباری
  SELECT COALESCE(sum(pa.amount), 0) INTO v_allocated
  FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id
  WHERE pa.invoice_id = p_invoice_id AND p.status = 'posted';
  SELECT COALESCE(sum(amount), 0) INTO v_credited
  FROM credit_notes WHERE invoice_id = p_invoice_id;
  IF v_grand < v_allocated + v_credited THEN
    RAISE EXCEPTION 'مبلغ جدید فاکتور (%) از دریافت‌ها و اسناد اعتباری ثبت‌شده (%) کمتر است.',
      v_grand, v_allocated + v_credited;
  END IF;

  v_rev := v_inv.version + 1;

  UPDATE invoices SET
    party_id = p_party_id, channel = p_channel, partner_id = p_partner_id,
    issue_date = v_eff_date, due_date = p_due_date, notes = NULLIF(p_notes, ''),
    subtotal = v_subtotal, discount_total = p_discount, shipping_cost = p_shipping,
    other_cost = p_other, grand_total = v_grand,
    updated_at = now(), version = v_rev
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
         0,
         COALESCE((i->>'discount')::bigint, 0),
         round((i->>'quantity')::numeric * (i->>'unit_price')::bigint)::bigint
           - COALESCE((i->>'discount')::bigint, 0),
         ord
  FROM jsonb_array_elements(p_items) WITH ORDINALITY AS t(i, ord);

  -- بهای تمام‌شده لحظه صدور، از تاریخ اثر (پورت issue_invoice)
  UPDATE invoice_items ii SET
    cost_price = CASE WHEN ii.variant_id IS NULL THEN 0 ELSE COALESCE(
      (SELECT h.cost FROM product_cost_history h
        WHERE h.variant_id = ii.variant_id AND h.effective_on <= v_eff_date
        ORDER BY h.effective_on DESC, h.id DESC LIMIT 1), 0) END,
    line_total = round(ii.quantity * ii.unit_price)::bigint - ii.discount
  WHERE ii.invoice_id = p_invoice_id;

  SELECT COALESCE(sum(line_total), 0), COALESCE(sum(round(quantity * cost_price)::bigint), 0)
    INTO v_subtotal, v_cost
  FROM invoice_items WHERE invoice_id = p_invoice_id;
  v_grand := v_subtotal - p_discount + p_shipping + p_other;
  IF v_grand < v_allocated + v_credited THEN
    RAISE EXCEPTION 'مبلغ نهایی جدید از دریافت‌های ثبت‌شده کمتر می‌شود.';
  END IF;

  -- ① معکوس سند حسابداری قبلی (event_key یکتا به ازای هر نسخه ویرایش)
  IF v_inv.journal_entry_id IS NOT NULL THEN
    v_jid := v_inv.journal_entry_id;
    PERFORM reverse_journal(v_jid,
      'invoice:' || p_invoice_id || ':rev' || v_rev || ':reverse',
      'برگشت سند فاکتور ' || v_number || ' پس از ویرایش',
      v_eff_date, p_user_id);
  END IF;

  -- ② سند جدید با مبالغ تازه (تراز: بدهکار = بستانکار)
  v_net := v_subtotal - p_discount;
  v_lines := v_lines || jsonb_build_array(jsonb_build_object(
    'account_code', '1201', 'party_id', p_party_id, 'debit', v_grand, 'credit', 0,
    'description', 'فروش ' || v_number || ' (ویرایش)'));
  IF v_net > 0 THEN
    v_lines := v_lines || jsonb_build_array(jsonb_build_object(
      'account_code', '4101', 'debit', 0, 'credit', v_net,
      'description', 'درآمد فروش ' || v_number || ' (ویرایش)'));
  END IF;
  IF p_shipping + p_other > 0 THEN
    v_lines := v_lines || jsonb_build_array(jsonb_build_object(
      'account_code', '4102', 'debit', 0, 'credit', p_shipping + p_other,
      'description', 'حمل و سایر درآمد ' || v_number || ' (ویرایش)'));
  END IF;

  v_new_jid := post_journal('invoice:' || p_invoice_id || ':rev' || v_rev,
    v_eff_date, 'ویرایش فاکتور ' || v_number || ' (نسخه ' || v_rev || ')',
    'invoice', p_invoice_id, v_lines, p_user_id);

  UPDATE invoices SET journal_entry_id = v_new_jid, updated_at = now()
  WHERE id = p_invoice_id;

  -- ③ ردیف تاریخچه + تازه‌سازی وضعیت تسویه
  INSERT INTO invoice_status_history (invoice_id, from_status, to_status, description, created_by, created_at)
  VALUES (p_invoice_id, v_inv.status, v_inv.status,
          'ویرایش فاکتور صادرشده (نسخه ' || v_rev || ') — سند حسابداری قبلی معکوس شد',
          p_user_id, now());

  PERFORM refresh_invoice_status(p_invoice_id, p_user_id);
  RETURN v_number;
END;
$$;
