<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Association letterhead for printable documents (receipts, statements). Works in Dompdf and on screen.
 *
 * @var string $logo    data URI or ''
 * @var bool   $small   compact size (A5)
 * @var bool   $for_pdf rendered by Dompdf
 */
$small = ! empty($small);
$for_pdf = ! empty($for_pdf);
$name = association('association_name');
$reg = association('registration_no');
$address = trim(association('address'));
$city_line = trim(association('city').(association('pincode') !== '' ? ' - '.association('pincode') : '').(association('state') !== '' ? ', '.association('state') : ''), ' ,-');
$contact = array();
if (association('mobile') !== '') { $contact[] = 'Mobile: '.association('mobile'); }
if (association('email') !== '') { $contact[] = 'Email: '.association('email'); }
$sub = $small ? 8 : 10;

// Association name on one line: it may use the empty right-hand cell too, so its room is the page
// content width minus the logo cell. Narrowest content width of the PDF (1.2 cm margins) and browser
// print (@page 14 mm A4 / 10 mm A5): A4 688px, A5 468px. Keep the usual size when it fits, otherwise
// reduce it just enough (measured with the PDF font); a name too long even at the minimum size wraps.
$cell = $logo !== '' ? ($small ? 56 : 80) : 0;
$room = ($small ? 468 : 688) - $cell;
$upper = mb_strtoupper($name);
$spacing = 0.3 * mb_strlen($upper);
$units = max(1, pdf_text_units($upper));
$fit = floor((($room * 0.96 - $spacing) * 1000 / $units) * 2) / 2;
$name_size = min($small ? 13 : 17, $fit);
$one_line = $name_size >= ($small ? 8.5 : 10);
if ( ! $one_line)
{
    $name_size = $small ? 8.5 : 10;
}
$name_style = 'font-size: '.$name_size.'px; font-weight: bold; color: #163d70; text-transform: uppercase; letter-spacing: 0.3px; line-height: 1.25;'.($one_line ? ' white-space: nowrap;' : '');
?>
<?php if ( ! $for_pdf && $one_line): ?>
<style>@media (max-width: 575.98px) { .lh-name { white-space: normal !important; } }</style>
<?php endif; ?>
<table style="width: 100%; border-collapse: collapse;">
    <tr>
        <?php if ($logo !== ''): ?>
            <td rowspan="2" style="width: <?= $cell ?>px; padding: 0; vertical-align: top;"><img src="<?= $logo ?>" alt="" style="width: <?= $small ? 52 : 74 ?>px;"></td>
        <?php endif; ?>
        <td<?= $logo !== '' ? ' colspan="2"' : '' ?> style="text-align: center; padding: 0; vertical-align: top;">
            <div class="lh-name" style="<?= $name_style ?>"><?= e($name) ?></div>
        </td>
    </tr>
    <tr>
        <td style="text-align: center; padding: 0; vertical-align: top;">
            <?php if ($reg !== ''): ?><div style="font-size: <?= $sub ?>px; color: #374151; line-height: 1.45;"><?= e(sys_setting('registration_label', 'Reg. No')) ?>: <?= e($reg) ?></div><?php endif; ?>
            <?php if ($address !== ''): ?><div style="font-size: <?= $sub ?>px; color: #374151; line-height: 1.45;"><?= e($address) ?></div><?php endif; ?>
            <?php if ($city_line !== ''): ?><div style="font-size: <?= $sub ?>px; color: #374151; line-height: 1.45;"><?= e($city_line) ?></div><?php endif; ?>
            <?php if ( ! empty($contact)): ?><div style="font-size: <?= $sub ?>px; color: #374151; line-height: 1.45;"><?= e(implode('  |  ', $contact)) ?></div><?php endif; ?>
        </td>
        <?php if ($logo !== ''): ?>
            <td style="width: <?= $cell ?>px; padding: 0;"></td>
        <?php endif; ?>
    </tr>
</table>
<div style="border-top: 2px solid #163d70; margin: <?= $small ? 6 : 10 ?>px 0 0;"></div>
