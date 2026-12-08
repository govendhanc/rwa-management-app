<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Month-wise paid / unpaid report - Dompdf PDF (A4 portrait).
 * Letterhead repeated on every page (fixed header in the top margin), logo watermark in the middle of
 * every page, "Page X of Y" added by Pdf_renderer. Same branding as the owner statement PDF.
 *
 * @var string               $from   YYYY-MM
 * @var string               $to     YYYY-MM
 * @var string               $status '' or a row status filter
 * @var array<string, mixed> $report Report_model::monthwise()
 * @var string               $logo   data URI or ''
 */
$months = $report['months'];
$t = $report['totals'];
$range = $from === $to ? date('F Y', strtotime($from.'-01')) : date('F Y', strtotime($from.'-01')).' to '.date('F Y', strtotime($to.'-01'));
$pdf_top = 155;   // 45 px (1.2 cm) + room for the letterhead; Dompdf A4 = 1122.5 px high at 96 px/in
$mark = logo_watermark_size($logo, 260);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Month-wise Paid / Unpaid - <?= e($range) ?></title>
<style>
    @page { margin: <?= $pdf_top ?>px 40px 50px 40px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5px; color: #1f2937; }
    .mw-head { position: fixed; top: -<?= $pdf_top - 45 ?>px; left: 0; right: 0; }
<?php if ($mark !== NULL): ?>
    .mw-mark { position: fixed; left: 0; right: 0; top: <?= (int) round(1122.5 / 2 - $pdf_top - $mark['h'] / 2) ?>px; text-align: center; z-index: -1; }
    .mw-mark img { width: <?= (int) $mark['w'] ?>px; height: <?= (int) $mark['h'] ?>px; opacity: 0.09; }
<?php endif; ?>
    table { width: 100%; border-collapse: collapse; }
    .title { text-align: center; font-weight: bold; letter-spacing: 1px; color: #163d70; font-size: 12px; margin: 4px 0 2px; }
    .sub { text-align: center; color: #4b5563; font-size: 8.5px; margin-bottom: 8px; }
    h3 { font-size: 10px; color: #163d70; margin: 14px 0 4px; border-bottom: 1px solid #163d70; padding-bottom: 2px; }
    .grid th { background: #eef2f8; padding: 4px 4px; border: 1px solid #d7dee8; text-align: left; font-size: 7.5px; text-transform: uppercase; }
    .grid td { padding: 3px 4px; border: 1px solid #d7dee8; }
    .grid thead { display: table-header-group; }
    .grid tr { page-break-inside: avoid; }
    .num { text-align: right; white-space: nowrap; }
    .tot td { background: #f8fafc; font-weight: bold; }
    .msum { color: #374151; margin-bottom: 4px; }
    .st-Paid { color: #047857; font-weight: bold; }
    .st-Partially { color: #a66b00; font-weight: bold; }
    .st-Unpaid { color: #b91c1c; font-weight: bold; }
    .note { margin-top: 10px; font-size: 7.5px; color: #6b7280; }
</style></head><body>
<?php if ($mark !== NULL): ?><div class="mw-mark"><img src="<?= $logo ?>" alt=""></div><?php endif; ?>
<div class="mw-head"><?php $this->load->view('documents/_letterhead', array('logo' => $logo, 'small' => FALSE, 'for_pdf' => TRUE)); ?></div>

<div class="title">MONTH-WISE PAID / UNPAID REPORT</div>
<div class="sub"><?= e($range) ?><?= $status !== '' ? ' &middot; owner rows: '.e($status).' only' : '' ?> &middot; Generated on <?= e(fmt_datetime(date('Y-m-d H:i:s'))) ?></div>

<?php if (empty($months)): ?>
    <p>No maintenance bills for <?= e($range) ?>.</p>
<?php else: ?>
<table class="grid">
    <thead><tr><th>Month</th><th class="num">Plots</th><th class="num">Owners</th><th class="num">Paid</th><th class="num">Partially Paid</th><th class="num">Unpaid</th><th class="num">Expected</th><th class="num">Waived</th><th class="num">Collected</th><th class="num">Outstanding</th></tr></thead>
    <tbody>
    <?php foreach ($months as $m): $s = $m['summary']; ?>
        <tr><td><?= e($m['label']) ?></td><td class="num"><?= (int) $s['plots'] ?></td><td class="num"><?= (int) $s['owners'] ?></td><td class="num"><?= (int) $s['paid_owners'] ?></td><td class="num"><?= (int) $s['partial_owners'] ?></td><td class="num"><?= (int) $s['unpaid_owners'] ?></td>
            <td class="num"><?= e(money($s['expected'])) ?></td><td class="num"><?= e(money($s['waived'])) ?></td><td class="num"><?= e(money($s['collected'])) ?></td><td class="num"><?= e(money($s['outstanding'])) ?></td></tr>
    <?php endforeach; ?>
        <tr class="tot"><td>Total</td><td class="num"><?= (int) $t['plots'] ?></td><td></td><td></td><td></td><td></td><td class="num"><?= e(money($t['expected'])) ?></td><td class="num"><?= e(money($t['waived'])) ?></td><td class="num"><?= e(money($t['collected'])) ?></td><td class="num"><?= e(money($t['outstanding'])) ?></td></tr>
    </tbody>
</table>

<?php foreach ($months as $m): $s = $m['summary']; ?>
    <h3><?= e($m['label']) ?></h3>
    <div class="msum">Plots <?= (int) $s['plots'] ?> &middot; Owners <?= (int) $s['owners'] ?> (Paid <?= (int) $s['paid_owners'] ?>, Partially Paid <?= (int) $s['partial_owners'] ?>, Unpaid <?= (int) $s['unpaid_owners'] ?>)
        &middot; Expected <?= e(money($s['expected'])) ?> &middot; Waived <?= e(money($s['waived'])) ?> &middot; Collected <?= e(money($s['collected'])) ?> &middot; <strong>Outstanding <?= e(money($s['outstanding'])) ?></strong></div>
    <table class="grid">
        <thead><tr><th style="width: 6%;">Plot</th><th>Owner</th><th class="num" style="width: 10%;">Maintenance</th><th class="num" style="width: 8%;">Waived</th><th class="num" style="width: 9%;">Paid</th><th style="width: 11%;">Payment Date</th><th style="width: 14%;">Receipt No</th><th style="width: 10%;">Status</th><th class="num" style="width: 10%;">Outstanding</th></tr></thead>
        <tbody>
        <?php $shown = 0; foreach ($m['rows'] as $r):
            if ($status !== '' && $r['status'] !== $status) { continue; } $shown++; ?>
            <tr>
                <td><?= e($r['plot']) ?></td>
                <td><?= e($r['owner_code'].' - '.$r['owner_name']) ?></td>
                <td class="num"><?= e(money($r['amount'])) ?></td>
                <td class="num"><?= e(money($r['waived'])) ?></td>
                <td class="num"><?= e(money($r['paid'])) ?></td>
                <td><?= e($r['payment_date']) ?></td>
                <td><?= e($r['receipt_no']) ?><?= $r['from_advance'] ? ' (advance)' : '' ?></td>
                <td class="st-<?= e(strtok($r['status'], ' ')) ?>"><?= e($r['status']) ?></td>
                <td class="num"><?= e(money($r['outstanding'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($shown === 0): ?><tr><td colspan="9" style="color: #6b7280;">No <?= e(strtolower($status)) ?> owners in this month.</td></tr><?php endif; ?>
        </tbody>
    </table>
<?php endforeach; ?>
<div class="note">Expected &minus; Waived &minus; Collected = Outstanding. Collected is the amount allocated to the month's bills, so an advance is counted once, in the month it paid ("advance" marks a month paid from earlier advance credit). Owners are counted once per month; Paid includes bills settled by waiver. Cancelled payments and bills are excluded; bills of inactive owners are included.</div>
<?php endif; ?>
</body></html>
