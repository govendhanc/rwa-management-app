<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Association branding for report pages printed with the browser (window.print()).
 * Hidden on screen. In print: the shared letterhead (documents/_letterhead.php) above the report and the
 * association logo as a light watermark in the middle of every printed page. Presentation only.
 *
 * @var string $report_title optional line printed below the letterhead
 */
$CI =& get_instance();
$CI->load->library('pdf_renderer');
$pb_logo = $CI->pdf_renderer->logo_data_uri(FALSE);
$pb_mark = logo_watermark_size($pb_logo, 260);
?>
<style>
    .print-branding, .print-watermark { display: none; }
    @media print {
        @page { size: A4; margin: 12mm 10mm 14mm; @bottom-right { content: "Page " counter(page) " of " counter(pages); font-size: 8pt; color: #6b7280; } }
        .print-branding { display: block; margin-bottom: 10px; }
        .print-branding .pb-title { text-align: center; font-weight: bold; color: #163d70; font-size: 15px; margin-top: 8px; }
        .print-branding .pb-generated { text-align: center; font-size: 10px; color: #4b5563; }
        .print-watermark { display: block; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: -1; pointer-events: none; }
        .print-watermark img { opacity: 0.09; }
        /* Plain table cells stay transparent so the watermark behind them is visible */
        .report-statement { --bs-table-bg: transparent; }
    }
</style>
<div class="print-branding">
    <?php $this->load->view('documents/_letterhead', array('logo' => $pb_logo, 'small' => FALSE, 'for_pdf' => FALSE)); ?>
    <?php if ( ! empty($report_title)): ?><div class="pb-title"><?= e($report_title) ?></div><?php endif; ?>
    <div class="pb-generated">Generated on <?= e(fmt_datetime(date('Y-m-d H:i:s'))) ?></div>
</div>
<?php if ($pb_mark !== NULL): ?>
<div class="print-watermark"><img src="<?= $pb_logo ?>" alt="" style="width: <?= (int) $pb_mark['w'] ?>px; height: <?= (int) $pb_mark['h'] ?>px;"></div>
<?php endif; ?>
