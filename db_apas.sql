USE db_apas;
CREATE TABLE tbl_company_code (
code_id INT PRIMARY KEY AUTO_INCREMENT,
company_code VARCHAR(10) NOT NULL,
company_name VARCHAR(100) NOT NULL,
code_status TINYINT NOT NULL DEFAULT 1, -- 1 for active
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_company_code ON tbl_company_code(company_code);
CREATE INDEX idx_company_name ON tbl_company_code(company_name);

CREATE TABLE tbl_logs (
log_id INT PRIMARY KEY AUTO_INCREMENT,
action VARCHAR(100) NOT NULL,
table_name VARCHAR(100) NOT NULL,
record_id INT(11) DEFAULT NULL,
details TEXT DEFAULT NULL,
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE tbl_profit_center (
center_id INT PRIMARY KEY AUTO_INCREMENT,
center_code VARCHAR(50) NOT NULL,
center_description VARCHAR(100) NOT NULL,
center_status TINYINT NOT NULL DEFAULT 1, -- 1 FOR ACTIVE
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_center_code ON tbl_profit_center(center_code);
CREATE INDEX idx_center_description ON tbl_profit_center(center_description);

CREATE TABLE tbl_counter (
counter_id INT PRIMARY KEY AUTO_INCREMENT,
counter_name VARCHAR(100) NOT NULL,
counter_code VARCHAR(10) NOT NULL,
company_code_id INT NOT NULL,
counter_status TINYINT NOT NULL DEFAULT 1,
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

CONSTRAINT fk_counter_company_code FOREIGN KEY (company_code_id) REFERENCES tbl_company_code(code_id)
ON UPDATE CASCADE
);

CREATE INDEX idx_counter_name ON tbl_counter(counter_name);
CREATE INDEX idx_counter_code ON tbl_counter(counter_code);

CREATE TABLE tbl_gl_accounts (
account_id INT PRIMARY KEY AUTO_INCREMENT,
account_number VARCHAR(50) NOT NULL,
account_name VARCHAR(250) NOT NULL,
assignment VARCHAR(250) NOT NULL,
reference_key VARCHAR(150) NULL,
account_status TINYINT NOT NULL DEFAULT 1,
account_type VARCHAR(10) NOT NULL DEFAULT 'S',
spgl_indicator VARCHAR(45) NULL,
create_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_account_number ON tbl_gl_accounts(account_number);
CREATE INDEX idx_account_name ON tbl_gl_accounts(account_name);

CREATE TABLE tbl_store (
store_id INT PRIMARY KEY AUTO_INCREMENT,
store_name VARCHAR(250) NOT NULL,
store_status TINYINT NOT NULL DEFAULT 1,
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_store_name ON tbl_store(store_name);

CREATE TABLE tbl_department (
department_id INT PRIMARY KEY AUTO_INCREMENT,
central_dept_id INT NOT NULL
);

CREATE TABLE tbl_cost_center (
    cc_id INT PRIMARY KEY AUTO_INCREMENT,
    cost_center VARCHAR(50) NOT NULL,
    department_id INT NULL,
    store_id INT NULL,
    type TINYINT NOT NULL DEFAULT 1,
    company_code_id INT NOT NULL,
    cc_status TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cc_department_id FOREIGN KEY (department_id) REFERENCES tbl_department(department_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_cc_store_id FOREIGN KEY (store_id) REFERENCES tbl_store(store_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_cc_company_code_id FOREIGN KEY (company_code_id) REFERENCES tbl_company_code(code_id)
        ON UPDATE CASCADE
) ENGINE=InnoDB;
CREATE INDEX idx_cc_department_id ON tbl_cost_center(department_id);
CREATE INDEX idx_cc_store_id ON tbl_cost_center(store_id);

CREATE VIEW vw_cost_center_details AS
SELECT
    cc.cc_id,
    cc.cost_center,
    cc.type,
    CASE cc.type
        WHEN 1 THEN 'Department'
        WHEN 0 THEN 'Store'
    END AS type_label,
    cc.cc_status,
    CASE cc.cc_status
        WHEN 1 THEN 'Active'
        WHEN 0 THEN 'Inactive'
    END AS cc_status_label,
    cc.created_at,

    -- Company code info
    cmp.code_id AS company_code_id,
    cmp.company_code,
    cmp.company_name,

    -- Local department info
    d.department_id,
    d.central_dept_id,

    -- Central department info (from db_appraisal)
    cd.department,

    -- Store info
    s.store_id,
    s.store_name,
    s.store_status,
    CASE s.store_status
        WHEN 1 THEN 'Active'
        WHEN 0 THEN 'Inactive'
    END AS store_status_label

FROM tbl_cost_center cc
LEFT JOIN tbl_company_code cmp ON cc.company_code_id = cmp.code_id
LEFT JOIN tbl_department d ON cc.department_id = d.department_id
LEFT JOIN db_appraisal.tbl_department cd ON d.central_dept_id = cd.id
LEFT JOIN tbl_store s ON cc.store_id = s.store_id;

CREATE TABLE tbl_category (
category_id INT PRIMARY KEY AUTO_INCREMENT,
category_name VARCHAR(150) NOT NULL,
category_status TINYINT DEFAULT 1, 
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_category_name ON tbl_category(category_name);

CREATE TABLE tbl_category_items (
cat_item_id INT PRIMARY KEY AUTO_INCREMENT,
category_id INT,
account_id INT,
cat_item_status TINYINT DEFAULT 1,
created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

CONSTRAINT fk_items_category_id FOREIGN KEY (category_id) REFERENCES tbl_category(category_id)
ON UPDATE CASCADE,

CONSTRAINT fk_items_account_id FOREIGN KEY (account_id) REFERENCES tbl_gl_accounts(account_id)
ON UPDATE CASCADE
);

CREATE TABLE tbl_employee_codes (
ec_id INT PRIMARY KEY AUTO_INCREMENT,
employee_id INT NOT NULL,
vendor_code VARCHAR(150) NOT NULL,
customer_code VARCHAR(150) NOT NULL,
ec_status TINYINT DEFAULT 1,
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE tbl_user_access (
access_id INT PRIMARY KEY AUTO_INCREMENT,
employee_id INT NOT NULL,
access_level VARCHAR(20) NOT NULL,
access_status TINYINT(1) NOT NULL DEFAULT 1,
assigned_by_employee_id INT NULL,
updated_by_employee_id INT NULL,
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
UNIQUE KEY uq_user_access_employee (employee_id),
KEY idx_user_access_level (access_level),
KEY idx_user_access_status (access_status)
);

CREATE OR REPLACE VIEW vw_employee_codes AS
SELECT
    ec.ec_id,
    ec.employee_id,
    ec.vendor_code,
    ec.customer_code,
    ec.ec_status,
    ec.created_at,
    e.empid,
    e.firstname,
    e.middlename,
    e.lastname,
    TRIM(CONCAT(e.firstname, ' ', COALESCE(e.middlename, ''), ' ', e.lastname)) AS full_name
FROM tbl_employee_codes ec
INNER JOIN db_appraisal.tbl_employeelist e ON e.id = ec.employee_id;

CREATE TABLE tbl_payroll_summary (
summary_id INT PRIMARY KEY AUTO_INCREMENT,
company_code_id INT,
month_period VARCHAR(150) NOT NULL,
period_cover VARCHAR(50) NOT NULL,
payroll_classification VARCHAR(150) NOT NULL,
run_type VARCHAR(150) NOT NULL,
uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,

CONSTRAINT fk_ps_company_code_id FOREIGN KEY (company_code_id) REFERENCES tbl_company_code(code_id)
ON UPDATE CASCADE
ON DELETE RESTRICT
);

CREATE TABLE tbl_payroll_details (
detail_id INT PRIMARY KEY AUTO_INCREMENT,
summary_id INT,
cc_id INT,
manning INT NOT NULL,
overtime DECIMAL(15, 2) NOT NULL DEFAULT 0,
gross_income DECIMAL(15, 2) NOT NULL DEFAULT 0,
sss DECIMAL(15, 2) NOT NULL DEFAULT 0,
sss_mpf DECIMAL(15, 2) NOT NULL DEFAULT 0,
phic DECIMAL(15, 2) NOT NULL DEFAULT 0,
hdmf DECIMAL(15, 2) NOT NULL DEFAULT 0,
additional_hdmf DECIMAL(15, 2) NOT NULL DEFAULT 0,
wtax DECIMAL(15, 2) NOT NULL DEFAULT 0,
sss_cal_loan_total DECIMAL(15, 2) NOT NULL DEFAULT 0,
hdmf_cal_loan_total DECIMAL(15, 2) NOT NULL DEFAULT 0,
other_loan_deductions DECIMAL(15, 2) NOT NULL DEFAULT 0,
total_deductions DECIMAL(15, 2) NOT NULL DEFAULT 0,
net_pay DECIMAL(15, 2) NOT NULL DEFAULT 0,
sss_ec_share DECIMAL(15, 2) NOT NULL DEFAULT 0,
sss_er_share DECIMAL(15, 2) NOT NULL DEFAULT 0,
sss_mpf_er DECIMAL(15, 2) NOT NULL DEFAULT 0,
phic_er_share DECIMAL(15, 2) NOT NULL DEFAULT 0,
hdmf_er_share DECIMAL(15, 2) NOT NULL DEFAULT 0,

CONSTRAINT fk_pd_summary_id FOREIGN KEY (summary_id) REFERENCES tbl_payroll_summary(summary_id)
ON UPDATE CASCADE
ON DELETE RESTRICT,

CONSTRAINT fk_pd_cc_id FOREIGN KEY (cc_id) REFERENCES tbl_cost_center(cc_id)
ON UPDATE CASCADE
ON DELETE RESTRICT
);

CREATE TABLE tbl_payroll_adjustments (
adjustment_id INT PRIMARY KEY AUTO_INCREMENT,
summary_id INT NOT NULL,
ec_id INT NOT NULL,
cat_item_id INT NOT NULL,
description VARCHAR(150),
amount DECIMAL(15,2) NOT NULL DEFAULT 0,

CONSTRAINT fk_pa_summary_id FOREIGN KEY (summary_id) REFERENCES tbl_payroll_summary(summary_id)
ON UPDATE CASCADE
ON DELETE RESTRICT,

CONSTRAINT fk_pa_ec_id FOREIGN KEY (ec_id) REFERENCES tbl_employee_codes(ec_id)
ON UPDATE CASCADE
ON DELETE RESTRICT,

CONSTRAINT fk_pa_cat_item_id FOREIGN KEY (cat_item_id) REFERENCES tbl_category_items(cat_item_id)
ON UPDATE CASCADE
ON DELETE RESTRICT
);
