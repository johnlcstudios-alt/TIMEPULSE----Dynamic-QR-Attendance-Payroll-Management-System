# TIMEPULSE Payroll Rules Design

This document explains **how** TIMEPULSE computes payroll, **where** every rate lives, and **which values must be verified against official sources** before production use.

## Design principles

1. **No hardcoded rates in code.** All statutory tables and multipliers are rows in `payroll_rule_sets` → `payroll_rules` / `statutory_contribution_rules`. The engine reads *approved, effective-dated* rule sets only.
2. **Versioned & effective-dated.** A payroll run pins one rule set (latest approved where `effective_from <= period_end` and `effective_to` null or `>= period_start`). Historical runs keep the rule-set id + a full JSON snapshot — opening an old payslip never recalculates with newer rates.
3. **Decimal-safe.** All arithmetic goes through `App\Core\Money` (BCMath, 2-dp money, half-up rounding at the money boundary). Database columns are `DECIMAL(12,2)`/`(12,4)`. Floating point is never used for amounts.
4. **Separation of duties.** Processing (`payroll.process`) and approval (`payroll.approve`) are distinct permissions; approvers cannot process and vice-versa in the demo role setup; the org owner is the final approver.
5. **Actual time ≠ payable time.** Recorded extra minutes become *pending overtime*; only approved OT authorizations (`attendance_adjustments` type `overtime` with `approved_minutes`) become payable.

## Core formulas

### Rate derivation (`payroll_rules` code `BASIC_MONTHLY_DIVISOR`, default **313**)

```
monthly-paid:  daily  = monthly_rate × 12 ÷ 313      (PH convention: 313 = avg working days/year, 6-day week)
               hourly = daily ÷ daily_hours           (from compensation profile, default 8)
daily-paid:    hourly = daily ÷ daily_hours
hourly-paid:   daily  = hourly × daily_hours
```

### Basic earnings

| Salary type | Basic |
|---|---|
| Monthly | `monthly_rate − (absent_days + unpaid_leave_days) × daily` (absence deduction is a policy rule, on by default) |
| Daily | `daily × (days_present + paid_leave_days)` |
| Hourly | `hourly × (regular_minutes + paid_leave_days × daily_hours × 60) ÷ 60` |

### Premium earnings (all minutes-based, from the approved timesheet)

| Code | Rule (seeded value) | Formula |
|---|---|---|
| `OT` | Overtime multiplier **1.25** (`OT_WEEKDAY`) | `hourly × ot_minutes/60 × 1.25` |
| `ND` | Night differential **10%** (`NIGHT_DIFFERENTIAL`, window 22:00–06:00 from org settings) | `hourly × nd_minutes/60 × 0.10` |
| `HOL_REG` | Regular holiday extra **100%** (`HOLIDAY_REGULAR_EXTRA`) | `hourly × minutes/60 × 1.00` on top of straight pay |
| `HOL_SPECIAL` | Special non-working holiday extra **30%** (`HOLIDAY_SPECIAL_EXTRA`) | `hourly × minutes/60 × 0.30` |
| `REST_DAY` | Rest day extra **30%** (`REST_DAY_EXTRA`) | `hourly × minutes/60 × 0.30` |

```
GROSS = BASIC + OT + ND + HOL_REG + HOL_SPECIAL + REST_DAY + allowances/bonuses
TOTAL_DEDUCTIONS = statutory_EE + withholding_tax + loan_installments(capped) + recurring_deductions
NET = GROSS − TOTAL_DEDUCTIONS
EMPLOYER_COST (separate, never deducted from employee) = SSS_ER + PH_ER + PBI_ER
```

### Statutory contributions

All computed on a **monthly-equivalent compensation** (`gross × 30.44 / period_days`), then prorated back to the period (`÷ periods_per_month`). Zero-gross periods produce zero contributions (no work → no premium).

| Agency | Config (seeded, **unverified**) | Notes |
|---|---|---|
| `SSS` | Bracket table `[from, to, EE, ER]` over monthly salary credit (2025-style, 52 brackets) | EE deducted; ER tracked separately; EC premium not modeled |
| `PHILHEALTH` | `{rate: 0.05, floor: 10000, ceiling: 100000}` | Monthly premium = rate × clamped basis; split 50/50 EE/ER |
| `PAGIBIG` | `{rate: 0.02, cap: 100}` | 2% capped at ₱100 EE and ₱100 ER |
| `BIR_TAX` | `monthly_brackets` + `semi_monthly_brackets` `[from, to, base_tax, pct, over]` | Table chosen by period span (≤16 days → semi-monthly); applied to `gross − EE contributions`; **minimum-wage exemption** honored via profile flag `minimum_wage_exempt` |

### Loans

`employee_loans` carry a running `balance`. Each locked payroll deducts `min(installment_amount, balance, affordable)` where `affordable = net_before_loans − Σ earlier loans` — **net pay can never go negative**; the unaffordable remainder defers. Lock time writes `loan_installments` rows and updates balances/status.

## Worked example (semi-monthly, hourly employee)

Hourly ₱100.00, 8h/day; period Nov 8–22 (15 days ⇒ `periods_per_month ≈ 2.0293`).
Timesheet (approved): 10 days present, `regular_minutes = 4800`, OT 60 min, ND 120 min.

```
BASIC = 100 × 4800/60            = 8,000.00
OT    = 100 × 1h × 1.25          =   125.00
ND    = 100 × 2h × 0.10          =    20.00
GROSS                            = 8,145.00

monthly_equiv = 8,145 × 2.0293 ≈ 16,528.90
SSS  bracket [16,250–16,749.99] EE 742.50 → prorated ≈ 365.94
PH   5% × 16,528.90 = 826.45; EE half → prorated ≈ 203.63
PBI  min(2% × 16,528.90, 100) = 100 → prorated ≈ 49.28
taxable = 8,145 − 618.85 = 7,526.15 → semi-monthly bracket ≤ 10,416.99 → TAX 0.00
NET ≈ 8,145.00 − 618.85 = 7,526.15
EMPLOYER ≈ SSS_ER 795 + PH_ER 203.63 + PBI_ER 49.28  (separate ledger)
```

(`tests/Feature/PayrollComputationTest.php` asserts the gross/OT/ND values exactly and the net = gross − deductions invariant.)

## 13th month pay & other Philippine rules

- **13th month** is modeled as a *bonus* earning component (`compensation_components` type `bonus`, taxable per component flag). A dedicated annual 13th-month run reuses the same engine with a year-end period; the ₱90,000 tax exclusion is not yet automated and must be handled via the tax config or manual adjustments — documented as a limitation.
- **Undertime deduction** is a policy rule (`UNDERTIME_DEDUCTION`, **off** by default) because automatic undertime deduction requires legal review; late minutes are tracked and reported but not auto-deducted.
- **Minimum wage earners** are exempt from withholding tax (TRAIN) — controlled by the compensation profile flag.

## ⚠️ Rules requiring official verification before production

The seeded v1 rule set is **functional but unverified** (`statutory_contribution_rules.verified_official = 0`). Before live payroll:

1. **SSS** — confirm the current contribution schedule (employer/employee shares, EC) at [sss.gov.ph](https://www.sss.gov.ph). Update the bracket JSON.
2. **PhilHealth** — confirm the current premium rate and floor/ceiling at [philhealth.gov.ph](https://www.philhealth.gov.ph).
3. **Pag-IBIG** — confirm rates and the compensation cap at [pagibigfund.gov.ph](https://www.pagibigfund.gov.ph).
4. **BIR** — confirm the current withholding tables (monthly + semi-monthly) and the minimum-wage exemption at [bir.gov.ph](https://www.bir.gov.ph).
5. **Holiday pay multipliers** — verify against the latest Labor Code implementations / DOLE advisories and the year's official holiday proclamation.
6. **Absenteeism / undertime deductions** — confirm company policy is lawful for the affected classification.

Workflow: create a new rule-set version (draft, copied from current) → edit values → **approve** → reprocess payroll. The UI flags unverified agencies at approval time, and every rule row stores a `reference_source` note.

## Where to change what

| Change | Where |
|---|---|
| Contribution tables | `statutory_contribution_rules.config` (new rule-set version) |
| OT / ND / holiday multipliers | `payroll_rules.params` (`OT_WEEKDAY`, `NIGHT_DIFFERENTIAL`, `HOLIDAY_*`, `REST_DAY_EXTRA`) |
| Monthly→daily divisor | `payroll_rules` `BASIC_MONTHLY_DIVISOR` |
| Night-diff window, grace minutes | `organization_settings` (per org) |
| Salary rates | Employee → Compensation profile (effective-dated) |
| Recurring allowances / deductions | Employee → Components |
