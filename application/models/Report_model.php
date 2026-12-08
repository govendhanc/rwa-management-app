<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Report queries (read-only). Amounts are DECIMAL strings; arithmetic is done in paise.
 */
class Report_model extends CI_Model
{
    /**
     * Owner-wise outstanding for bills up to (and including) the month of $as_of.
     *
     * @param array{as_of: string, owner_id?: int, plot?: string, owner_status?: string, only_due?: bool} $f
     * @return array<int, array<string, mixed>>
     */
    public function outstanding(array $f): array
    {
        $this->load->model('rate_model');
        $category = $this->rate_model->category_sql('built_status');
        $period_end = date('Y-m-01', strtotime($f['as_of']));

        $sql = "SELECT o.id AS owner_id, o.owner_code, o.owner_name, o.mobile, o.status,
                       hh.plots, hh.house_nos,
                       COALESCE(hh.constructed_plots, 0) AS constructed_plots, COALESCE(hh.vacant_plots, 0) AS vacant_plots,
                       COALESCE(m.billed, 0) AS total_due, COALESCE(m.waived, 0) AS total_waived,
                       COALESCE(m.paid, 0) AS total_paid, COALESCE(m.outstanding, 0) AS outstanding,
                       COALESCE(m.open_bills, 0) AS open_bills, m.oldest_due,
                       lp.last_payment_date, COALESCE(cr.credit, 0) AS advance_credit
                FROM owners o
                LEFT JOIN (SELECT owner_id,
                                  GROUP_CONCAT(plot_no ORDER BY CAST(plot_no AS UNSIGNED), plot_no SEPARATOR ', ') AS plots,
                                  GROUP_CONCAT(COALESCE(NULLIF(house_no, ''), '-') ORDER BY CAST(plot_no AS UNSIGNED), plot_no SEPARATOR ', ') AS house_nos,
                                  SUM(status = 'Active' AND ($category) = 'Constructed') AS constructed_plots,
                                  SUM(status = 'Active' AND ($category) = 'Vacant Plot') AS vacant_plots
                           FROM houses WHERE owner_id IS NOT NULL GROUP BY owner_id) hh ON hh.owner_id = o.id
                LEFT JOIN (SELECT owner_id, SUM(amount) AS billed, SUM(waived_amount) AS waived, SUM(paid_amount) AS paid,
                                  SUM(balance_amount) AS outstanding, SUM(balance_amount > 0) AS open_bills,
                                  MIN(CASE WHEN balance_amount > 0 THEN period_start END) AS oldest_due
                           FROM maintenance WHERE record_status = 'Active' AND period_start <= ? GROUP BY owner_id) m ON m.owner_id = o.id
                LEFT JOIN (SELECT owner_id, MAX(payment_date) AS last_payment_date FROM payments WHERE status = 'Active' GROUP BY owner_id) lp ON lp.owner_id = o.id
                LEFT JOIN (SELECT owner_id, SUM(unallocated_amount) AS credit FROM payments WHERE status = 'Active' GROUP BY owner_id) cr ON cr.owner_id = o.id
                WHERE o.is_deleted = 0";
        $params = array($period_end);

        if ( ! empty($f['owner_id']))
        {
            $sql .= ' AND o.id = ?';
            $params[] = (int) $f['owner_id'];
        }
        if (isset($f['plot']) && $f['plot'] !== '')
        {
            $sql .= ' AND EXISTS (SELECT 1 FROM houses h2 WHERE h2.owner_id = o.id AND (h2.plot_no = ? OR h2.house_no = ?))';
            $params[] = $f['plot'];
            $params[] = $f['plot'];
        }
        if ( ! empty($f['owner_status']))
        {
            $sql .= ' AND o.status = ?';
            $params[] = $f['owner_status'];
        }
        if ( ! empty($f['only_due']))
        {
            $sql .= ' AND COALESCE(m.outstanding, 0) > 0';
        }
        $sql .= ' ORDER BY COALESCE(m.outstanding, 0) DESC, CAST(SUBSTRING_INDEX(COALESCE(hh.plots, \'999999\'), \',\', 1) AS UNSIGNED), o.owner_name';
        return $this->db->query($sql, $params)->result_array();
    }

    /**
     * Month-wise collection for a year (monthly bills only).
     *
     * @return array<int, array<string, mixed>>
     */
    public function collection(int $year): array
    {
        return $this->db->query(
            'SELECT * FROM v_monthly_collection WHERE billing_year = ? ORDER BY billing_month',
            array($year)
        )->result_array();
    }

    /**
     * @return int[] Years that have generated maintenance (newest first), always including this year.
     */
    public function billing_years(): array
    {
        $years = array_map('intval', array_column($this->db->query('SELECT DISTINCT billing_year FROM maintenance_batches ORDER BY billing_year DESC')->result_array(), 'billing_year'));
        if ( ! in_array((int) date('Y'), $years, TRUE))
        {
            array_unshift($years, (int) date('Y'));
        }
        rsort($years);
        return $years;
    }

    /**
     * Owner statement (ledger) between two dates.
     * Debit = maintenance charges (dated on the first of the billing month).
     * Credit = payments (payment date) and waivers/discounts (adjustment date).
     * Cancelled payments, cancelled bills and reversed adjustments are excluded.
     * A negative balance is advance credit.
     *
     * @return array{opening: string, entries: array<int, array<string, mixed>>, total_charges: string, total_payments: string,
     *               total_adjustments: string, closing: string}
     */
    public function statement(int $owner_id, string $from, string $to): array
    {
        $before = function (string $sql) use ($owner_id, $from): int {
            return to_paise_signed($this->db->query($sql, array($owner_id, $from))->row()->total);
        };
        $opening = $before("SELECT COALESCE(SUM(amount), 0) AS total FROM maintenance WHERE owner_id = ? AND record_status = 'Active' AND period_start < ?")
            - $before("SELECT COALESCE(SUM(a.amount), 0) AS total FROM maintenance_adjustments a JOIN maintenance m ON m.id = a.maintenance_id
                       WHERE m.owner_id = ? AND m.record_status = 'Active' AND a.status = 'Active' AND a.adjustment_date < ?")
            - $before("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE owner_id = ? AND status = 'Active' AND payment_date < ?");

        $entries = array();
        foreach ($this->db->query(
            "SELECT m.id, m.period_start AS entry_date, m.billing_year, m.billing_month, m.amount, m.charge_type, h.plot_no, h.house_no
             FROM maintenance m JOIN houses h ON h.id = m.house_id
             WHERE m.owner_id = ? AND m.record_status = 'Active' AND m.period_start BETWEEN ? AND ?",
            array($owner_id, $from, $to))->result_array() as $r)
        {
            $entries[] = array('date' => $r['entry_date'], 'order' => 1, 'type' => 'Charge', 'ref' => 'Bill #'.$r['id'],
                'description' => ($r['charge_type'] === 'Monthly' ? 'Maintenance ' : $r['charge_type'].' ').period_label((int) $r['billing_year'], (int) $r['billing_month']).' - Plot '.$r['plot_no'],
                'debit' => to_paise_signed($r['amount']), 'credit' => 0);
        }
        foreach ($this->db->query(
            "SELECT a.id, a.adjustment_date, a.adjustment_type, a.amount, a.reason, m.billing_year, m.billing_month, h.plot_no
             FROM maintenance_adjustments a JOIN maintenance m ON m.id = a.maintenance_id JOIN houses h ON h.id = m.house_id
             WHERE m.owner_id = ? AND m.record_status = 'Active' AND a.status = 'Active' AND a.adjustment_date BETWEEN ? AND ?",
            array($owner_id, $from, $to))->result_array() as $r)
        {
            $entries[] = array('date' => $r['adjustment_date'], 'order' => 3, 'type' => 'Adjustment', 'ref' => $r['adjustment_type'],
                'description' => $r['adjustment_type'].' - '.period_label((int) $r['billing_year'], (int) $r['billing_month']).', Plot '.$r['plot_no'].' ('.$r['reason'].')',
                'debit' => 0, 'credit' => to_paise_signed($r['amount']));
        }
        foreach ($this->db->query(
            "SELECT p.id, p.payment_date, p.amount, p.payment_mode, p.transaction_ref, p.unallocated_amount, r.receipt_no, r.period_label
             FROM payments p LEFT JOIN receipts r ON r.payment_id = p.id
             WHERE p.owner_id = ? AND p.status = 'Active' AND p.payment_date BETWEEN ? AND ?",
            array($owner_id, $from, $to))->result_array() as $r)
        {
            $entries[] = array('date' => $r['payment_date'], 'order' => 2, 'type' => 'Payment', 'ref' => (string) $r['receipt_no'],
                'description' => 'Payment by '.$r['payment_mode'].($r['transaction_ref'] ? ' ('.$r['transaction_ref'].')' : '').($r['period_label'] ? ' - '.$r['period_label'] : ''),
                'debit' => 0, 'credit' => to_paise_signed($r['amount']));
        }

        usort($entries, function ($a, $b) {
            return array($a['date'], $a['order']) <=> array($b['date'], $b['order']);
        });

        $balance = $opening;
        $charges = $payments = $adjustments = 0;
        foreach ($entries as &$e)
        {
            $balance += $e['debit'] - $e['credit'];
            $e['balance'] = from_paise($balance);
            if ($e['type'] === 'Charge') { $charges += $e['debit']; }
            if ($e['type'] === 'Payment') { $payments += $e['credit']; }
            if ($e['type'] === 'Adjustment') { $adjustments += $e['credit']; }
            $e['debit'] = $e['debit'] > 0 ? from_paise($e['debit']) : '';
            $e['credit'] = $e['credit'] > 0 ? from_paise($e['credit']) : '';
        }
        unset($e);

        return array(
            'opening'           => from_paise($opening),
            'entries'           => $entries,
            'total_charges'     => from_paise($charges),
            'total_payments'    => from_paise($payments),
            'total_adjustments' => from_paise($adjustments),
            'closing'           => from_paise($balance),
        );
    }

    /**
     * Income & expense summary for a date range, with the cash position before it.
     *
     * @return array<string, mixed>
     */
    public function income_expense(string $from, string $to): array
    {
        $sum = function (string $sql, array $params): int {
            return to_paise_signed($this->db->query($sql, $params)->row()->total);
        };

        $collection = $sum("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE status = 'Active' AND payment_date BETWEEN ? AND ?", array($from, $to));
        $by_mode = $this->db->query(
            "SELECT payment_mode AS label, SUM(amount) AS total, COUNT(*) AS cnt FROM payments
             WHERE status = 'Active' AND payment_date BETWEEN ? AND ? GROUP BY payment_mode ORDER BY total DESC",
            array($from, $to))->result_array();
        $other = $this->db->query(
            "SELECT source AS label, SUM(amount) AS total, COUNT(*) AS cnt FROM other_incomes
             WHERE status = 'Active' AND income_date BETWEEN ? AND ? GROUP BY source ORDER BY total DESC",
            array($from, $to))->result_array();
        $expenses = $this->db->query(
            "SELECT c.name AS label, SUM(e.amount) AS total, COUNT(*) AS cnt FROM expenses e JOIN expense_categories c ON c.id = e.category_id
             WHERE e.status = 'Active' AND e.expense_date BETWEEN ? AND ? GROUP BY c.name ORDER BY total DESC",
            array($from, $to))->result_array();

        $other_total = 0;
        foreach ($other as $o) { $other_total += to_paise_signed($o['total']); }
        $expense_total = 0;
        foreach ($expenses as $x) { $expense_total += to_paise_signed($x['total']); }

        $income_total = $collection + $other_total;
        $net = $income_total - $expense_total;

        // Fund position from the fund ledger (Fund_model): the association opening balance replaces
        // everything recorded on or before its date. When that date falls inside this period, the
        // difference is shown as "brought forward" so Opening + Brought forward + Net = Closing.
        $this->load->model('fund_model');
        $opening = $this->fund_model->balance_at(date('Y-m-d', strtotime($from.' -1 day')));
        $closing = $this->fund_model->balance_at($to);
        $ob = $this->fund_model->active_opening();
        $spans_opening = $ob !== NULL && $ob['opening_date'] >= $from && $ob['opening_date'] <= $to;
        $brought_forward = $spans_opening ? $closing - $opening - $net : 0;
        return array(
            'collection'     => from_paise($collection),
            'by_mode'        => $by_mode,
            'other'          => $other,
            'other_total'    => from_paise($other_total),
            'income_total'   => from_paise($income_total),
            'expenses'       => $expenses,
            'expense_total'  => from_paise($expense_total),
            'net'            => from_paise($net),
            'opening'        => from_paise($opening),
            'brought_forward' => $spans_opening ? from_paise($brought_forward) : NULL,
            'opening_entry'  => $ob,
            'closing'        => from_paise($closing),
        );
    }

    /**
     * Month-wise paid / unpaid report: one row per monthly maintenance bill (plot) between two months,
     * grouped by month with a summary per month. Read-only.
     *
     * Figures come from the bills themselves, exactly like the Monthly Collection report
     * (v_monthly_collection): expected = amount, collected = paid_amount, waived = waived_amount,
     * outstanding = balance_amount, status = payment_status. Payment dates and receipt numbers come from
     * the ACTIVE allocations of ACTIVE payments to each bill, so a payment is shown against the month(s) it
     * was allocated to and is never counted twice; an advance used later appears once, under the month it
     * paid, marked "advance". Bills of inactive or removed owners are kept (historical records).
     *
     * @param string $from first month, YYYY-MM-01
     * @param string $to   last month, YYYY-MM-01
     * @return array{months: array<int, array<string, mixed>>, totals: array<string, mixed>, unallocated_bills: int}
     */
    public function monthwise(string $from, string $to): array
    {
        $bills = $this->db->query(
            "SELECT m.id, m.billing_year, m.billing_month, m.plot_category, m.amount, m.paid_amount, m.waived_amount,
                    m.balance_amount, m.payment_status,
                    h.plot_no, h.block, h.house_no,
                    o.id AS owner_id, o.owner_code, o.owner_name, o.status AS owner_status, o.is_deleted AS owner_deleted,
                    a.allocated, a.payment_dates, a.receipt_nos, a.from_advance
             FROM maintenance m
             JOIN houses h ON h.id = m.house_id
             JOIN owners o ON o.id = m.owner_id
             LEFT JOIN (
                 SELECT pa.maintenance_id,
                        SUM(pa.amount) AS allocated,
                        GROUP_CONCAT(DISTINCT p.payment_date ORDER BY p.payment_date SEPARATOR ',') AS payment_dates,
                        GROUP_CONCAT(DISTINCT r.receipt_no ORDER BY r.receipt_no SEPARATOR ', ') AS receipt_nos,
                        MAX(pa.allocation_source = 'Advance Adjustment') AS from_advance
                 FROM payment_allocations pa
                 JOIN maintenance mm ON mm.id = pa.maintenance_id AND mm.period_start BETWEEN ? AND ?
                 JOIN payments p ON p.id = pa.payment_id AND p.status = 'Active'
                 LEFT JOIN receipts r ON r.payment_id = p.id AND r.status = 'Active'
                 WHERE pa.status = 'Active'
                 GROUP BY pa.maintenance_id
             ) a ON a.maintenance_id = m.id
             WHERE m.record_status = 'Active' AND m.charge_type = 'Monthly' AND m.period_start BETWEEN ? AND ?
             ORDER BY m.billing_year, m.billing_month, CAST(h.plot_no AS UNSIGNED), h.plot_no",
            array($from, $to, $from, $to)
        )->result_array();

        $status_label = array('Paid' => 'Paid', 'Partially Paid' => 'Partially Paid', 'Pending' => 'Unpaid', 'Waived' => 'Waived');
        $keys = array('expected', 'waived', 'collected', 'outstanding');
        $months = array();
        $grand = array_fill_keys($keys, 0) + array('plots' => 0);
        $unallocated = 0;

        foreach ($bills as $b)
        {
            $ym = sprintf('%04d-%02d', $b['billing_year'], $b['billing_month']);
            if ( ! isset($months[$ym]))
            {
                $months[$ym] = array('period' => $ym, 'label' => period_label((int) $b['billing_year'], (int) $b['billing_month']),
                    'rows' => array(), 'sum' => array_fill_keys($keys, 0), 'owners' => array());
            }
            $amount = to_paise_signed($b['amount']);
            $paid = to_paise_signed($b['paid_amount']);
            $waived = to_paise_signed($b['waived_amount']);
            $balance = to_paise_signed($b['balance_amount']);
            if (to_paise_signed($b['allocated'] ?? '0') !== $paid)
            {
                $unallocated++;   // paid amount recorded on the bill without matching payment allocations (e.g. imported data)
            }

            $dates = array();
            foreach (array_filter(explode(',', (string) $b['payment_dates'])) as $d)
            {
                $dates[] = fmt_date($d);
            }
            $owner_note = (int) $b['owner_deleted'] === 1 ? ' (removed)' : ($b['owner_status'] === 'Inactive' ? ' (inactive)' : '');
            $months[$ym]['rows'][] = array(
                'plot'         => $b['plot_no'],
                'block'        => (string) $b['block'],
                'house_no'     => (string) $b['house_no'],
                'owner_code'   => $b['owner_code'],
                'owner_name'   => $b['owner_name'].$owner_note,
                'category'     => (string) $b['plot_category'],
                'amount'       => from_paise($amount),
                'waived'       => from_paise($waived),
                'paid'         => from_paise($paid),
                'payment_date' => implode(', ', $dates),
                'receipt_no'   => (string) $b['receipt_nos'],
                'from_advance' => (int) $b['from_advance'] === 1,
                'status'       => $status_label[$b['payment_status']] ?? $b['payment_status'],
                'outstanding'  => from_paise($balance),
            );

            $sum =& $months[$ym]['sum'];
            $sum['expected'] += $amount;
            $sum['waived'] += $waived;
            $sum['collected'] += $paid;
            $sum['outstanding'] += $balance;
            unset($sum);

            // Owner position for the month (an owner with several plots is counted once)
            $o =& $months[$ym]['owners'][(int) $b['owner_id']];
            $o = array('paid' => ($o['paid'] ?? 0) + $paid, 'balance' => ($o['balance'] ?? 0) + $balance);
            unset($o);
        }

        foreach ($months as &$m)
        {
            $paid_owners = $partial_owners = $unpaid_owners = 0;
            foreach ($m['owners'] as $o)
            {
                if ($o['balance'] <= 0)
                {
                    $paid_owners++;          // nothing left to pay (paid in full, or settled by waiver)
                }
                elseif ($o['paid'] > 0)
                {
                    $partial_owners++;
                }
                else
                {
                    $unpaid_owners++;
                }
            }
            foreach ($keys as $k)
            {
                $grand[$k] += $m['sum'][$k];
            }
            $grand['plots'] += count($m['rows']);
            $due = $m['sum']['expected'] - $m['sum']['waived'];
            $m['summary'] = array(
                'plots'          => count($m['rows']),
                'owners'         => count($m['owners']),
                'paid_owners'    => $paid_owners,
                'partial_owners' => $partial_owners,
                'unpaid_owners'  => $unpaid_owners,
                'expected'       => from_paise($m['sum']['expected']),
                'waived'         => from_paise($m['sum']['waived']),
                'collected'      => from_paise($m['sum']['collected']),
                'outstanding'    => from_paise($m['sum']['outstanding']),
                'collection_pct' => $due > 0 ? round($m['sum']['collected'] * 100 / $due, 2) : 0,
            );
            unset($m['sum'], $m['owners']);
        }
        unset($m);

        return array(
            'months'            => array_values($months),
            'totals'            => array(
                'plots'       => $grand['plots'],
                'expected'    => from_paise($grand['expected']),
                'waived'      => from_paise($grand['waived']),
                'collected'   => from_paise($grand['collected']),
                'outstanding' => from_paise($grand['outstanding']),
            ),
            'unallocated_bills' => $unallocated,
        );
    }
}
