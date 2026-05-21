-- =============================================================================
-- AP Payroll — consolidated database views
-- =============================================================================
-- Run this script on your PRIMARY app schema (e.g. db_apas / DB_NAME from .env).
-- Views reference db_appraisal.* for HR tables — adjust the schema name if yours differs.
--
-- MySQL 5.7.7+ / 8.x: CREATE OR REPLACE VIEW
-- Review column names if your physical tables differ from what the PHP models expect.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1) Company codes (maintenance + reporting) — alias of tbl_company_code + labels
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_company_codes AS
SELECT
    cc.code_id,
    cc.company_code,
    cc.company_name,
    cc.code_status,
    CASE cc.code_status
        WHEN 1 THEN 'Active'
        ELSE 'Inactive'
    END AS code_status_label
FROM tbl_company_code cc;

-- -----------------------------------------------------------------------------
-- 2) Department: AP maintenance row + central (HR) name
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_department_unified AS
SELECT
    d.department_id,
    d.central_dept_id,
    cd.id       AS appraisal_department_id,
    cd.department AS department_name
FROM tbl_department d
INNER JOIN db_appraisal.tbl_department cd ON cd.id = d.central_dept_id;

-- -----------------------------------------------------------------------------
-- 3) Cost center grid — matches CostCenter::getAll / PayrollUpload / PayrollReport
--    type: 1 = Department, 0 = Store (see assets/js/maintenance/costcenter.js)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_cost_center AS
SELECT
    cc.cc_id,
    cc.cost_center,
    cc.type,
    CASE cc.type
        WHEN 1 THEN 'Department'
        WHEN 0 THEN 'Store'
        ELSE 'Unknown'
    END AS type_label,
    cc.cc_status,
    CASE cc.cc_status
        WHEN 1 THEN 'Active'
        ELSE 'Inactive'
    END AS cc_status_label,
    cc.company_code_id,
    comp.company_code,
    comp.company_name,
    cc.department_id,
    d.central_dept_id,
    cd.department AS department,
    cc.store_id,
    s.store_name
FROM tbl_cost_center cc
LEFT JOIN tbl_company_code comp ON comp.code_id = cc.company_code_id
LEFT JOIN tbl_department d ON d.department_id = cc.department_id
LEFT JOIN db_appraisal.tbl_department cd ON cd.id = d.central_dept_id
LEFT JOIN tbl_store s ON s.store_id = cc.store_id;

-- -----------------------------------------------------------------------------
-- 4) Employee codes maintenance grid — matches EmployeeCode::getAll
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_employee_codes AS
SELECT
    ec.ec_id,
    ec.employee_id,
    ec.vendor_code,
    ec.customer_code,
    ec.ec_status,
    e.empid,
    e.firstname,
    e.middlename,
    e.lastname,
    TRIM(CONCAT(
        COALESCE(e.firstname, ''),
        ' ',
        COALESCE(NULLIF(TRIM(e.middlename), ''), ''),
        ' ',
        COALESCE(e.lastname, '')
    )) AS full_name
FROM tbl_employee_codes ec
LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id;

-- -----------------------------------------------------------------------------
-- 5) Counters + company — matches Counter::getAll join
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_counter AS
SELECT
    c.counter_id,
    c.counter_code,
    c.counter_name,
    c.company_code_id,
    c.counter_status,
    cc.company_code,
    cc.company_name,
    CASE c.counter_status
        WHEN 1 THEN 'Active'
        ELSE 'Inactive'
    END AS counter_status_label
FROM tbl_counter c
LEFT JOIN tbl_company_code cc ON cc.code_id = c.company_code_id;

-- -----------------------------------------------------------------------------
-- 6) Payroll summary header + company (PayrollSummary / PayrollReport / Accrual)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_payroll_summary AS
SELECT
    ps.summary_id,
    ps.company_code_id,
    ps.month_period,
    ps.period_cover,
    ps.payroll_classification,
    ps.run_type,
    ps.uploaded_at,
    cc.company_code,
    cc.company_name,
    cc.code_status AS company_code_status
FROM tbl_payroll_summary ps
LEFT JOIN tbl_company_code cc ON cc.code_id = ps.company_code_id;

-- -----------------------------------------------------------------------------
-- 7) Payroll detail lines + resolved department label + cost center context
--    (depends on vw_cost_center)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_payroll_details_enriched AS
SELECT
    pd.detail_id,
    pd.summary_id,
    pd.cc_id,
    pd.department_id,
    pd.department_name,
    pd.manning,
    pd.overtime,
    pd.gross_income,
    pd.sss,
    pd.sss_mpf,
    pd.phic,
    pd.hdmf,
    pd.additional_hdmf,
    pd.wtax,
    pd.sss_cal_loan_total,
    pd.hdmf_cal_loan_total,
    pd.other_loan_deductions,
    pd.total_deductions,
    pd.net_pay,
    pd.sss_ec_share,
    pd.sss_er_share,
    pd.sss_mpf_er,
    pd.phic_er_share,
    pd.hdmf_er_share,
    vcc.cost_center,
    vcc.department  AS cc_department,
    vcc.store_name,
    vcc.company_code_id,
    apd.department  AS appraisal_department_name,
    COALESCE(
        NULLIF(TRIM(vcc.department), ''),
        apd.department,
        NULLIF(TRIM(pd.department_name), ''),
        ''
    ) AS department_resolved
FROM tbl_payroll_details pd
LEFT JOIN vw_cost_center vcc ON vcc.cc_id = pd.cc_id
LEFT JOIN tbl_department pd_dep ON pd_dep.department_id = pd.department_id
LEFT JOIN db_appraisal.tbl_department apd ON apd.id = pd_dep.central_dept_id;

-- -----------------------------------------------------------------------------
-- 8) Payroll adjustments + employee + GL + category (PayrollReport deduction preview)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_payroll_adjustments_enriched AS
SELECT
    pa.adjustment_id,
    pa.summary_id,
    pa.ec_id,
    pa.cat_item_id,
    pa.description,
    pa.amount,
    ec.vendor_code,
    ec.customer_code,
    ec.employee_id,
    e.empid,
    TRIM(CONCAT(
        COALESCE(e.firstname, ''),
        ' ',
        COALESCE(NULLIF(TRIM(e.middlename), ''), ''),
        ' ',
        COALESCE(e.lastname, '')
    )) AS employee_name,
    TRIM(CONCAT(
        COALESCE(e.firstname, ''),
        ' ',
        COALESCE(e.lastname, '')
    )) AS first_last_name,
    ga.account_number,
    ga.account_name,
    ga.account_type,
    ga.spgl_indicator,
    ga.assignment AS gl_assignment,
    ga.reference_key,
    c.category_name,
    COALESCE(ga.account_name, c.category_name, 'ADJUSTMENT') AS label
FROM tbl_payroll_adjustments pa
LEFT JOIN tbl_employee_codes ec ON ec.ec_id = pa.ec_id
LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id
LEFT JOIN tbl_category_items ci ON ci.cat_item_id = pa.cat_item_id
LEFT JOIN tbl_gl_accounts ga ON ga.account_id = ci.account_id
LEFT JOIN tbl_category c ON c.category_id = ci.category_id;

-- -----------------------------------------------------------------------------
-- 9) Category item ↔ GL ↔ category (maintenance / mapping / reports)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_category_item_gl AS
SELECT
    ci.cat_item_id,
    ci.category_id,
    ci.account_id,
    ci.cat_item_status,
    c.category_name,
    c.category_status,
    ga.account_number,
    ga.account_name,
    ga.reference_key,
    ga.assignment,
    ga.account_status
FROM tbl_category_items ci
INNER JOIN tbl_gl_accounts ga ON ga.account_id = ci.account_id
LEFT JOIN tbl_category c ON c.category_id = ci.category_id;

-- -----------------------------------------------------------------------------
-- 10) User access directory (UserAccess listings / admin)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_user_access_profile AS
SELECT
    ua.access_id,
    ua.employee_id,
    ua.access_level,
    ua.access_status,
    ua.assigned_by_employee_id,
    ua.updated_by_employee_id,
    ua.created_at,
    ua.updated_at,
    e.empid,
    e.firstname,
    e.middlename,
    e.lastname,
    e.email,
    e.deptid AS deptid,
    e.posid AS posid,
    d.department AS department
FROM tbl_user_access ua
INNER JOIN db_appraisal.tbl_employeelist e ON e.id = ua.employee_id
LEFT JOIN db_appraisal.tbl_department d ON d.id = e.deptid;

-- -----------------------------------------------------------------------------
-- 11) Audit log lines + actor name (AuditLogs::getPaginated)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_audit_log_lines AS
SELECT
    l.log_id,
    l.user_id,
    l.action,
    l.table_name,
    l.record_id,
    l.details,
    l.created_at,
    ua.employee_id,
    ua.access_level,
    NULLIF(TRIM(CONCAT_WS(' ', e.firstname, e.middlename, e.lastname)), '') AS user_name,
    e.empid
FROM tbl_logs l
LEFT JOIN tbl_user_access ua ON l.user_id = ua.access_id
LEFT JOIN db_appraisal.tbl_employeelist e ON ua.employee_id = e.id;

-- -----------------------------------------------------------------------------
-- 12) Active GL accounts (GlobalLoader pattern)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_gl_accounts_active AS
SELECT
    account_id,
    account_number,
    account_name,
    reference_key,
    assignment,
    account_status
FROM tbl_gl_accounts
WHERE account_status = 1;

-- -----------------------------------------------------------------------------
-- 13) Active stores (GlobalLoader pattern)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_store_active AS
SELECT
    store_id,
    store_name,
    store_status
FROM tbl_store
WHERE store_status = 1;

-- -----------------------------------------------------------------------------
-- 14) Active categories (GlobalLoader pattern)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_category_active AS
SELECT
    category_id,
    category_name,
    category_status
FROM tbl_category
WHERE category_status = 1;

-- -----------------------------------------------------------------------------
-- 15) Notifications + recipient HR id (optional admin / reporting)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_notifications_enriched AS
SELECT
    n.notification_id,
    n.recipient_employee_id,
    n.type,
    n.title,
    n.message,
    n.is_read,
    n.created_at,
    e.empid,
    NULLIF(TRIM(CONCAT_WS(' ', e.firstname, e.middlename, e.lastname)), '') AS recipient_name
FROM tbl_notifications n
LEFT JOIN db_appraisal.tbl_employeelist e ON e.id = n.recipient_employee_id;

-- -----------------------------------------------------------------------------
-- 16) Active roles (UserRole maintenance)
-- -----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_user_roles_active AS
SELECT
    role_id,
    role_name,
    role_status,
    created_at
FROM tbl_user_roles
WHERE role_status = 1;

-- =============================================================================
-- End of views script
-- =============================================================================
