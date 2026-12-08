<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Month-wise paid / unpaid report (read-only).
 *
 * @var string               $from   YYYY-MM
 * @var string               $to     YYYY-MM
 * @var string               $status '' or a row status filter
 * @var array<string, mixed> $report Report_model::monthwise()
 */
$months = $report['months'];
$t = $report['totals'];
$range = $from === $to ? date('F Y', strtotime($from.'-01')) : date('F Y', strtotime($from.'-01')).' to '.date('F Y', strtotime($to.'-01'));
$title = 'Month-wise Paid / Unpaid Report - '.$range.($status !== '' ? ' ('.$status.' only)' : '');
$q = http_build_query(array('from' => $from, 'to' => $to, 'status' => $status));
$status_class = array('Paid' => 'bg-success', 'Partially Paid' => 'text-bg-warning', 'Unpaid' => 'bg-danger', 'Waived' => 'bg-secondary');

// Data for the two-sheet Excel download (month summary + owner details)
$excel = array('title' => $title, 'summary' => array(), 'details' => array());
foreach ($months as $m)
{
    $s = $m['summary'];
    $excel['summary'][] = array($m['label'], $s['plots'], $s['owners'], $s['paid_owners'], $s['partial_owners'], $s['unpaid_owners'],
        $s['expected'], $s['waived'], $s['collected'], $s['outstanding']);
    foreach ($m['rows'] as $r)
    {
        if ($status !== '' && $r['status'] !== $status) { continue; }
        $excel['details'][] = array($m['label'], $r['plot'], $r['owner_code'], $r['owner_name'], $r['amount'], $r['waived'], $r['paid'],
            $r['payment_date'], $r['receipt_no'].($r['from_advance'] ? ' (advance)' : ''), $r['status'], $r['outstanding']);
    }
}
?>
<form method="get" action="<?= e(site_url('reports/monthwise')) ?>" class="card mb-3 no-print" data-ajax="false">
    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <div><label class="form-label small mb-1" for="from">From month</label><input type="month" class="form-control form-control-sm" id="from" name="from" value="<?= e($from) ?>"></div>
        <div><label class="form-label small mb-1" for="to">To month</label><input type="month" class="form-control form-control-sm" id="to" name="to" value="<?= e($to) ?>"></div>
        <div><label class="form-label small mb-1" for="status">Owner rows</label>
            <select class="form-select form-select-sm" id="status" name="status"><?= select_options(array('' => 'All', 'Paid' => 'Paid', 'Partially Paid' => 'Partially Paid', 'Unpaid' => 'Unpaid', 'Waived' => 'Waived'), $status) ?></select></div>
        <button type="submit" class="btn btn-sm btn-primary" data-no-loading><i class="fa-solid fa-filter me-1"></i>Show</button>
        <div class="ms-auto d-flex gap-2">
            <a href="<?= e(site_url('reports/monthwise-pdf?'.$q)) ?>" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-file-pdf me-1"></i>Full PDF</a>
            <button type="button" class="btn btn-sm btn-outline-success" id="monthwiseExcel" <?= empty($months) ? 'disabled' : '' ?>><i class="fa-solid fa-file-excel me-1"></i>Full Excel</button>
        </div>
    </div>
    <div class="card-footer small text-muted">Up to 24 months. "Owner rows" narrows the owner list only; month summaries always cover every bill of the month. Full PDF / Full Excel contain the month summaries and the owner rows.</div>
</form>

<?php if ((int) $report['unallocated_bills'] > 0): ?>
    <div class="alert alert-info small"><i class="fa-solid fa-circle-info me-1"></i><?= (int) $report['unallocated_bills'] ?> bill(s) in this range have a paid amount that is not linked to a payment (for example data imported before the portal). Their paid amount is taken from the bill, so they may show no payment date or receipt.</div>
<?php endif; ?>

<?php if (empty($months)): ?>
    <div class="alert alert-info">No maintenance bills for <?= e($range) ?>.</div>
<?php else: ?>
<div class="card mb-3">
    <div class="card-header">Month summary &middot; <?= e($range) ?></div>
    <div class="card-body">
        <table class="table table-hover w-100 report-table" id="mwSummary" data-title="Month-wise Summary - <?= e($range) ?>">
            <thead><tr><th>Month</th><th class="text-end">Plots</th><th class="text-end">Owners</th><th class="text-end">Paid</th><th class="text-end">Partially Paid</th><th class="text-end">Unpaid</th><th class="text-end">Expected</th><th class="text-end">Waived</th><th class="text-end">Collected</th><th class="text-end">Outstanding</th></tr></thead>
            <tbody>
            <?php foreach ($months as $i => $m): $s = $m['summary']; ?>
                <tr>
                    <td data-order="<?= $i ?>"><?= e($m['label']) ?></td>
                    <td class="text-end"><?= (int) $s['plots'] ?></td>
                    <td class="text-end"><?= (int) $s['owners'] ?></td>
                    <td class="text-end"><?= (int) $s['paid_owners'] ?></td>
                    <td class="text-end"><?= (int) $s['partial_owners'] ?></td>
                    <td class="text-end"><?= (int) $s['unpaid_owners'] ?></td>
                    <td class="text-end amount"><?= e(money($s['expected'])) ?></td>
                    <td class="text-end amount"><?= e(money($s['waived'])) ?></td>
                    <td class="text-end amount"><?= e(money($s['collected'])) ?></td>
                    <td class="text-end amount fw-semibold"><?= e(money($s['outstanding'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th>Total</th><th class="text-end"><?= (int) $t['plots'] ?></th><th></th><th></th><th></th><th></th><th class="text-end amount"><?= e(money($t['expected'])) ?></th><th class="text-end amount"><?= e(money($t['waived'])) ?></th><th class="text-end amount"><?= e(money($t['collected'])) ?></th><th class="text-end amount"><?= e(money($t['outstanding'])) ?></th></tr></tfoot>
        </table>
        <p class="small text-muted mb-0 mt-2">Owners are counted once per month: <strong>Paid</strong> = nothing left to pay for the month (paid in full or settled by waiver), <strong>Partially Paid</strong> = part paid, <strong>Unpaid</strong> = nothing paid. Expected &minus; Waived &minus; Collected = Outstanding. Collected is the amount allocated to that month's bills, so an advance counts once, in the month it paid.</p>
    </div>
</div>

<div class="card">
    <div class="card-header">Owner details<?= $status !== '' ? ' &middot; '.e($status).' only' : '' ?></div>
    <div class="card-body">
        <table class="table table-hover w-100 report-table" id="mwDetail" data-title="<?= e($title) ?>">
            <thead><tr><th>Month</th><th>Plot</th><th>Owner</th><th class="text-end">Maintenance</th><th class="text-end">Waived</th><th class="text-end">Paid</th><th>Payment Date</th><th>Receipt No</th><th>Status</th><th class="text-end">Outstanding</th></tr></thead>
            <tbody>
            <?php foreach ($months as $i => $m): foreach ($m['rows'] as $r):
                if ($status !== '' && $r['status'] !== $status) { continue; } ?>
                <tr>
                    <td data-order="<?= $i ?>"><?= e($m['label']) ?></td>
                    <td data-order="<?= e(sprintf('%08d', (int) $r['plot'])) ?>"><?= e($r['plot']) ?></td>
                    <td><?= e($r['owner_code'].' - '.$r['owner_name']) ?></td>
                    <td class="text-end amount"><?= e(money($r['amount'])) ?></td>
                    <td class="text-end amount"><?= e(money($r['waived'])) ?></td>
                    <td class="text-end amount"><?= e(money($r['paid'])) ?></td>
                    <td><?= e($r['payment_date']) ?></td>
                    <td><?= e($r['receipt_no']) ?><?= $r['from_advance'] ? ' <span class="badge text-bg-light">advance</span>' : '' ?></td>
                    <td><span class="badge rounded-pill <?= $status_class[$r['status']] ?? 'bg-secondary' ?>"><?= e($r['status']) ?></span></td>
                    <td class="text-end amount fw-semibold"><?= e(money($r['outstanding'])) ?></td>
                </tr>
            <?php endforeach; endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<script type="application/json" id="mwData"><?= json_encode($excel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
