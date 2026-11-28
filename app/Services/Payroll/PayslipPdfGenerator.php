<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Logger;

/**
 * Generates professional PDF payslips with Dompdf from the STORED payroll
 * snapshot (never recalculated). Includes a verification QR.
 */
final class PayslipPdfGenerator
{
    private function basePath(string $relative = ''): string
    {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', dirname(__DIR__, 3));
        }
        return BASE_PATH . ($relative !== '' ? '/' . ltrim($relative, '/') : '');
    }
    /**
     * Generate PDFs for all payslips of a period lacking a file.
     * @return int number of failures
     */
    public function generateForPeriod(int $orgId, int $periodId): int
    {
        $rows = Database::select(
            'SELECT ps.id AS payslip_id, ps.file_path AS ps_file_path, pi.employee_id
             FROM payslips ps
             JOIN payroll_items pi ON pi.id = ps.payroll_item_id
             WHERE pi.period_id = ? AND pi.organization_id = ?',
            [$periodId, $orgId]
        );
        $failures = 0;
        foreach ($rows as $row) {
            if ($row['ps_file_path'] !== null && is_file($this->basePath($row['ps_file_path']))) {
                continue;
            }
            try {
                $this->generateForPayslip($orgId, (int)$row['payslip_id']);
            } catch (\Throwable $e) {
                $failures++;
                Logger::error('Payslip PDF generation failed', ['payslip_id' => $row['payslip_id'], 'error' => $e->getMessage()]);
            }
        }
        return $failures;
    }

    public function generateForPayslip(int $orgId, int $payslipId): string
    {
        $payslip = Database::selectOne('SELECT * FROM payslips WHERE id = ? AND organization_id = ?', [$payslipId, $orgId]);
        if ($payslip === null) {
            throw new \RuntimeException('Payslip not found.');
        }
        $item = Database::selectOne('SELECT * FROM payroll_items WHERE id = ?', [$payslip['payroll_item_id']]);
        if ($item === null) {
            throw new \RuntimeException('Payroll item not found.');
        }
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ?', [$orgId]);
        $employee = Database::selectOne('SELECT * FROM employees WHERE id = ?', [$item['employee_id']]);
        $period = Database::selectOne('SELECT * FROM payroll_periods WHERE id = ?', [$item['period_id']]);
        $employment = Database::selectOne(
            'SELECT er.*, d.name AS department_name, p.name AS position_name
             FROM employment_records er
             LEFT JOIN departments d ON d.id = er.department_id
             LEFT JOIN positions p ON p.id = er.position_id
             WHERE er.employee_id = ? AND er.is_current = 1',
            [$item['employee_id']]
        );
        $earnings = Database::select('SELECT * FROM payroll_earning_lines WHERE payroll_item_id = ? ORDER BY id', [$item['id']]);
        $deductions = Database::select("SELECT * FROM payroll_deduction_lines WHERE payroll_item_id = ? AND share = 'employee' ORDER BY id", [$item['id']]);
        $employerLines = Database::select("SELECT * FROM payroll_deduction_lines WHERE payroll_item_id = ? AND share = 'employer' ORDER BY id", [$item['id']]);
        $snapshot = json_decode($item['snapshot'] ?? '{}', true) ?: [];

        $verificationUrl = $this->verificationUrl($payslip['verification_code_hash'] ?? '');
        // Note: the QR encodes the verification hash reference; the public page
        // is served by /payslip-verify with the one-time display code only.
        $qrSvg = '';
        try {
            $qr = new \App\Services\DynamicQR\QrCredentialService();
            $qrSvg = $qr->renderQrSvg($payslip['payslip_number'] . '|' . substr((string)$payslip['verification_code_hash'], 0, 24), 110);
        } catch (\Throwable) {
            $qrSvg = '';
        }

        $currency = $org['currency'] ?? 'PHP';
        $html = $this->renderHtml($org, $employee, $employment, $period, $payslip, $item, $earnings, $deductions, $employerLines, $snapshot, $qrSvg, $currency);

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        $dir = $this->basePath('storage/payslips/org_' . $orgId);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $relative = 'storage/payslips/org_' . $orgId . '/' . $payslip['payslip_number'] . '.pdf';
        file_put_contents($this->basePath($relative), $dompdf->output());
        Database::update('payslips', ['file_path' => $relative], 'id = ?', [$payslipId]);
        return $relative;
    }

    private function verificationUrl(string $hash): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . base_url() . '/payslip-verify';
    }

    private function renderHtml(array $org, array $employee, ?array $employment, array $period, array $payslip, array $item, array $earnings, array $deductions, array $employerLines, array $snapshot, string $qrSvg, string $currency): string
    {
        $esc = static fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
        $fmt = static function ($amount) use ($currency) {
            return $currency . ' ' . number_format((float)$amount, 2);
        };
        $fullName = trim($employee['first_name'] . ' ' . ($employee['middle_name'] ? substr($employee['middle_name'], 0, 1) . '. ' : '') . $employee['last_name'] . ($employee['suffix'] ? ' ' . $employee['suffix'] : ''));

        $earnRows = '';
        $earnTotal = 0.0;
        foreach ($earnings as $line) {
            if ((float)$line['amount'] == 0.0 && $line['code'] !== 'BASIC') {
                continue;
            }
            $earnTotal += (float)$line['amount'];
            $earnRows .= '<tr><td>' . $esc($line['name']) . '</td><td class="num">' . $fmt($line['amount']) . '</td></tr>';
        }
        $dedRows = '';
        $dedTotal = 0.0;
        foreach ($deductions as $line) {
            if ((float)$line['amount'] == 0.0) {
                continue;
            }
            $dedTotal += (float)$line['amount'];
            $dedRows .= '<tr><td>' . $esc($line['name']) . '</td><td class="num">' . $fmt($line['amount']) . '</td></tr>';
        }
        $erRows = '';
        foreach ($employerLines as $line) {
            if ((float)$line['amount'] == 0.0) {
                continue;
            }
            $erRows .= '<tr><td>' . $esc($line['name']) . '</td><td class="num">' . $fmt($line['amount']) . '</td></tr>';
        }

        $qrHtml = $qrSvg !== ''
            ? '<img src="data:image/svg+xml;base64,' . base64_encode($qrSvg) . '" width="86" height="86">'
            : '';

        $ruleVersion = $snapshot['rule_set']['version'] ?? '';
        $ruleName = $snapshot['rule_set']['name'] ?? '';
        $orgAddressLine = trim(($org['address'] ?? '') . (($org['city'] ?? '') !== '' ? ', ' . $org['city'] : ''));

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #1e293b; margin: 0; }
  .sheet { width: 100%; }
  .head { width: 100%; border-bottom: 2.5px solid #4f46e5; padding-bottom: 10px; margin-bottom: 14px; }
  .head table { width: 100%; }
  .brand { font-size: 19px; font-weight: bold; color: #0f172a; letter-spacing: .5px; }
  .brand-sub { font-size: 9px; color: #64748b; }
  .org-name { font-size: 13px; font-weight: bold; }
  .org-meta { font-size: 9.5px; color: #475569; }
  h2 { font-size: 13px; margin: 0 0 10px; color: #0f172a; }
  .meta { width: 100%; margin-bottom: 12px; }
  .meta td { padding: 2.5px 0; font-size: 10px; vertical-align: top; }
  .meta .lbl { color: #64748b; width: 90px; }
  table.lines { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
  table.lines th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .06em; color: #64748b; border-bottom: 1px solid #cbd5e1; padding: 4px 0; }
  table.lines td { padding: 3.5px 0; border-bottom: 0.5px solid #e2e8f0; font-size: 10.5px; }
  .num { text-align: right; font-variant-numeric: tabular-nums; }
  .totals td { font-weight: bold; border-top: 1.5px solid #0f172a; border-bottom: none; font-size: 11px; }
  .net-box { width: 100%; background: #eef2ff; border: 1.5px solid #4f46e5; border-radius: 6px; padding: 9px 12px; margin-top: 4px; }
  .net-box td { font-size: 12px; }
  .net-amount { font-size: 16px; font-weight: bold; color: #1e1b4b; text-align: right; }
  .cols { width: 100%; }
  .cols td { vertical-align: top; width: 50%; padding-right: 10px; }
  .cols td:last-child { padding-left: 10px; padding-right: 0; }
  .foot { margin-top: 16px; border-top: 1px solid #cbd5e1; padding-top: 8px; font-size: 8.5px; color: #64748b; }
  .qr-cell { width: 100px; text-align: right; }
  .sec-title { font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: .05em; color: #4f46e5; margin: 8px 0 4px; }
</style>
</head>
<body>
<div class="sheet">
  <div class="head">
    <table>
      <tr>
        <td>
          <div class="brand">TIMEPULSE</div>
          <div class="brand-sub">Dynamic QR Attendance &amp; Payroll Management</div>
        </td>
        <td style="text-align:right">
          <div class="org-name">{$esc($org['name'])}</div>
          <div class="org-meta">{$esc($orgAddressLine)}</div>
          <div class="org-meta">{$esc($org['contact_email'])}</div>
        </td>
      </tr>
    </table>
  </div>

  <h2>Pay Slip · {$esc($payslip['payslip_number'])}</h2>
  <table class="meta">
    <tr>
      <td class="lbl">Employee</td><td><strong>{$esc($fullName)}</strong></td>
      <td class="lbl">Pay period</td><td>{$esc(date('M j', strtotime($period['start_date'])))} – {$esc(date('M j, Y', strtotime($period['end_date'])))}</td>
    </tr>
    <tr>
      <td class="lbl">Employee no.</td><td>{$esc($employee['employee_number'])}</td>
      <td class="lbl">Pay date</td><td>{$esc($period['pay_date'] ? date('M j, Y', strtotime($period['pay_date'])) : '—')}</td>
    </tr>
    <tr>
      <td class="lbl">Department</td><td>{$esc($employment['department_name'] ?? '—')}</td>
      <td class="lbl">Position</td><td>{$esc($employment['position_name'] ?? '—')}</td>
    </tr>
  </table>

  <table class="cols"><tr><td>
    <div class="sec-title">Earnings</div>
    <table class="lines">
      {$earnRows}
      <tr class="totals"><td>Gross Earnings</td><td class="num">{$fmt($item['gross_pay'])}</td></tr>
    </table>
  </td><td>
    <div class="sec-title">Deductions</div>
    <table class="lines">
      {$dedRows}
      <tr class="totals"><td>Total Deductions</td><td class="num">{$fmt($item['total_deductions'])}</td></tr>
    </table>
  </td></tr></table>

  <table class="net-box">
    <tr>
      <td><strong>NET PAY</strong></td>
      <td class="net-amount">{$fmt($item['net_pay'])}</td>
    </tr>
  </table>

  <div class="sec-title" style="margin-top:12px">Employer contributions (not deducted from employee)</div>
  <table class="lines">{$erRows}</table>

  <table style="width:100%; margin-top:14px"><tr>
    <td style="font-size:8.5px; color:#64748b">
      Rule set: {$esc($ruleName)} v{$esc($ruleVersion)} · Batch {$esc((string)($snapshot['batch'] ?? ''))}<br>
      This payslip reflects stored payroll results and is not recalculated when opened.<br>
      Verify at {$esc($this->verificationUrl(''))} with payslip no. {$esc($payslip['payslip_number'])}
    </td>
    <td class="qr-cell">{$qrHtml}</td>
  </tr></table>

  <div class="foot">
    Generated by TIMEPULSE on {$esc(date('M j, Y g:i A'))} · Payslip ID {$esc((string)$payslip['id'])}
  </div>
</div>
</body>
</html>
HTML;
    }
}
