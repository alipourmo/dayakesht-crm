<?php
$m = $metrics;
$cards = [
    ['فروش امروز', money($m['salesToday']), 'bi-calendar-day', '', 'invoices'],
    ['فروش بازه انتخابی', money($m['salesRange']), 'bi-graph-up-arrow', 'lime', 'invoices'],
    ['فاکتورهای صادرشده', fa_number($m['invoiceCount']), 'bi-receipt', '', 'invoices'],
    ['مشتریان فعال', fa_number($m['activeCustomers']), 'bi-people', '', 'parties'],
    ['مطالبات از مشتریان', money($m['receivables']), 'bi-arrow-down-left-circle', 'warn', 'reports/receivables'],
    ['بدهی به همکاران', money($m['commissionPayable']), 'bi-person-badge', 'danger', 'commissions'],
    ['هزینه‌های بازه', money($m['expenses']), 'bi-wallet2', '', 'expenses'],
    ['سود ناخالص فروش', money($m['grossProfit']), 'bi-coin', 'lime', 'reports'],
];
$incomeExpense = array_map(fn($r) => ['label' => jalali_date($r['label']), 'income' => (int) $r['income'], 'expense' => (int) $r['expense']], $charts['incomeExpense']);
$trendLabels = array_map(fn($r) => jalali_date($r['label']), $charts['trend']);
$trendValues = array_map(fn($r) => intdiv((int)$r['value'], 10), $charts['trend']);
$channelNames = ['direct'=>'مستقیم','partner'=>'پورسانتی','collaboration'=>'همکاری'];
$channelLabels = array_map(fn($r) => $channelNames[$r['label']] ?? $r['label'], $charts['channels']);
$channelValues = array_map(fn($r) => intdiv((int)$r['value'], 10), $charts['channels']);
?>
<div class="page-actions">
  <div><h2 class="h5 fw-bold mb-1">نمای عملیاتی کسب‌وکار</h2><p class="text-muted small mb-0">همه اعداد از فاکتورها، تراکنش‌ها و اسناد حسابداری محاسبه می‌شوند.</p></div>
  <form class="filters" method="get">
    <div><label class="form-label">از تاریخ</label><input class="form-control" name="from" value="<?= e(jalali_date($from)) ?>" placeholder="1403/01/01"></div>
    <div><label class="form-label">تا تاریخ</label><input class="form-control" name="to" value="<?= e(jalali_date($to)) ?>" placeholder="1403/12/29"></div>
    <button class="btn btn-primary"><i class="bi bi-funnel"></i> اعمال بازه</button>
  </form>
</div>
<div class="stat-strip mb-4">
  <?php foreach ($cards as [$label,$value,$icon,$class,$link]): ?>
    <a href="<?= e(url($link)) ?>" class="text-decoration-none"><div class="card metric-card <?= e($class) ?>"><span class="metric-icon"><i class="bi <?= e($icon) ?>"></i></span><div><div class="metric-label"><?= e($label) ?></div><div class="metric-value text-dark"><?= $value ?></div></div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3 mb-4">
  <div class="col-xl-8"><div class="card h-100"><div class="card-header">روند فروش <span class="text-muted small fw-normal">(تومان)</span></div><div class="card-body chart-box"><canvas id="salesTrend"></canvas></div></div></div>
  <div class="col-xl-4"><div class="card h-100"><div class="card-header">فروش به تفکیک کانال</div><div class="card-body chart-box"><canvas id="salesChannel"></canvas></div></div></div>
</div>
<div class="row g-3 mb-4">
  <div class="col-lg-4"><div class="card h-100"><div class="card-header">وضعیت پورسانت</div><div class="card-body">
    <div class="info-list"><div class="info-item"><small>پورسانت محاسبه‌شده</small><strong><?= money($m['commissionCalculated']) ?></strong></div><div class="info-item"><small>قابل پرداخت</small><strong class="text-primary"><?= money($m['commissionEligible']) ?></strong></div><div class="info-item"><small>پرداخت‌شده</small><strong class="text-success"><?= money($m['commissionPaid']) ?></strong></div><div class="info-item"><small>فاکتورهای تسویه‌نشده</small><strong><?= fa_number($m['unpaidInvoices']) ?></strong></div></div>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header d-flex justify-content-between">چک‌های نزدیک سررسید <a class="small" href="<?= e(url('checks')) ?>">همه</a></div><div class="card-body p-0"><div class="table-responsive"><table class="table table-sm"><tbody>
    <?php if (!$m['dueChecks']): ?><tr><td class="empty-state">چکی نزدیک سررسید نیست.</td></tr><?php endif; ?>
    <?php foreach ($m['dueChecks'] as $check): ?><tr><td><strong><?= e($check['number']) ?></strong><small class="d-block text-muted"><?= e($check['type'] === 'received' ? 'دریافتی' : 'پرداختی') ?> — <?= e(jalali_date($check['due_date'])) ?></small></td><td class="text-money text-end"><?= money($check['amount']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header d-flex justify-content-between">آخرین فعالیت‌ها <a class="small" href="<?= e(url('audit')) ?>">همه</a></div><div class="card-body p-0"><div class="table-responsive"><table class="table table-sm"><tbody>
    <?php if (!$activities): ?><tr><td class="empty-state">فعالیتی ثبت نشده است.</td></tr><?php endif; ?>
    <?php foreach ($activities as $activity): ?><tr><td><strong><?= e($activity['user_name'] ?? 'سامانه') ?></strong><small class="d-block text-muted"><?= e($activity['description'] ?: $activity['action']) ?> — <?= e(jalali_date($activity['created_at'], true)) ?></small></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div></div>
</div>
<div class="row g-3 mb-4">
  <div class="col-lg-6"><div class="card"><div class="card-header">فروش به تفکیک محصول</div><div class="card-body chart-box"><canvas id="productChart"></canvas></div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-header">عملکرد همکاران فروش</div><div class="card-body chart-box"><canvas id="partnerChart"></canvas></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card"><div class="card-header">فروش به تفکیک مشتری</div><div class="card-body chart-box"><canvas id="customerChart"></canvas></div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-header">درآمد و هزینه در بازه</div><div class="card-body chart-box"><canvas id="incomeExpenseChart"></canvas></div></div></div>
</div>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 dkChart('salesTrend','line',<?= json_encode($trendLabels,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,[{label:'فروش',data:<?= json_encode($trendValues) ?>,borderColor:'#0D4741',backgroundColor:'rgba(215,254,148,.35)',fill:true,tension:.3}]);
 dkChart('salesChannel','doughnut',<?= json_encode($channelLabels,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,[{data:<?= json_encode($channelValues) ?>,backgroundColor:['#0D4741','#D7FE94','#6c9e94']}]);
 dkChart('productChart','bar',<?= json_encode(array_column($charts['products'],'label'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,[{label:'فروش',data:<?= json_encode(array_map(fn($r)=>intdiv((int)$r['value'],10),$charts['products'])) ?>,backgroundColor:'#0D4741'}],{indexAxis:'y'});
 dkChart('partnerChart','bar',<?= json_encode(array_column($charts['partners'],'label'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,[{label:'فروش',data:<?= json_encode(array_map(fn($r)=>intdiv((int)$r['value'],10),$charts['partners'])) ?>,backgroundColor:'#8fbf32'}],{indexAxis:'y'});
 dkChart('customerChart','bar',<?= json_encode(array_column($charts['customers'],'label'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,[{label:'فروش',data:<?= json_encode(array_map(fn($r)=>intdiv((int)$r['value'],10),$charts['customers'])) ?>,backgroundColor:'#6c9e94'}],{indexAxis:'y'});
 const incomeExpense=<?= json_encode($incomeExpense,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 dkChart('incomeExpenseChart','line',incomeExpense.map(r=>r.label),[{label:'درآمد',data:incomeExpense.map(r=>Math.trunc(Number(r.income)/10)),borderColor:'#0D4741',tension:.3},{label:'هزینه',data:incomeExpense.map(r=>Math.trunc(Number(r.expense)/10)),borderColor:'#c05b5b',tension:.3}]);
});
</script>
