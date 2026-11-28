<?php

declare(strict_types=1);

namespace App\Modules\Payslips\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;

/**
 * Org-side payslip listing and download.
 */
final class PayslipsController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $payslips = Database::select(
            'SELECT ps.*, e.first_name, e.last_name, e.employee_number,
                    pp.name AS period_name, pp.start_date, pp.end_date, pp.pay_date,
                    pi.gross_pay, pi.net_pay, pi.total_deductions
             FROM payslips ps
             JOIN payroll_items pi ON pi.id = ps.payroll_item_id
             JOIN employees e ON e.id = pi.employee_id
             JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE ps.organization_id = ?
             ORDER BY ps.published_at DESC, e.last_name LIMIT 500',
            [$orgId]
        );
        return $this->view('organization.payslips', [
            'title' => 'Payslips',
            'payslips' => $payslips,
            'currency' => \App\Core\TenantContext::currency(),
        ]);
    }

    public function download(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $payslip = Database::selectOne('SELECT * FROM payslips WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($payslip === null) {
            throw new NotFoundException('Payslip not found.');
        }
        $path = BASE_PATH . '/' . ltrim((string)$payslip['file_path'], '/');
        if ($payslip['file_path'] === null || !is_file($path)) {
            // Attempt on-demand generation from the stored snapshot.
            (new \App\Services\Payroll\PayslipPdfGenerator())->generateForPayslip($orgId, $id);
            $payslip = Database::selectOne('SELECT * FROM payslips WHERE id = ?', [$id]);
            $path = BASE_PATH . '/' . ltrim((string)$payslip['file_path'], '/');
            if (!is_file($path)) {
                throw new NotFoundException('The payslip PDF could not be generated.');
            }
        }
        Database::run('UPDATE payslips SET downloaded_count = downloaded_count + 1 WHERE id = ?', [$id]);
        Audit::record('payslip_downloaded_org', 'payroll', 'payslip', $id);
        return Response::download(file_get_contents($path), basename($payslip['file_path']), 'application/pdf');
    }
}
