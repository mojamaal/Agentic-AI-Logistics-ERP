<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('hr.view');
$depts = ['management' => 'Management', 'sales' => 'Sales', 'operations' => 'Operations', 'documentation' => 'Documentation', 'customs' => 'Customs', 'transport' => 'Transport', 'warehouse' => 'Warehouse', 'accounts' => 'Accounts'];
// Salaries are only editable (and shown) with payroll permission.
$pay = can('hr.payroll');
crud_page([
    'table' => 'employees', 'entity' => 'employee', 'title' => 'Employees', 'singular' => 'Employee', 'subtitle' => 'People, departments, pay, targets and responsibilities.', 'perm' => 'hr.payroll', 'view_perm' => 'hr.view', 'active_flag' => null,
    'order' => 't.department, t.full_name', 'search' => ['full_name', 'emp_no', 'designation'],
    'columns' => array_values(array_filter([['emp_no', 'No.', 'mono'], ['full_name', 'Name'], ['department', 'Department', 'fmt' => fn($r) => e(ucfirst($r['department']))], ['designation', 'Designation'], $pay ? ['basic_salary', 'Basic', 'money'] : null, ['monthly_target', 'GP target', 'money'], $pay ? ['commission_pct', 'Commission %', 'num'] : null, ['status', 'Status', 'badge']])),
    'fields' => [
        ['name' => 'emp_no', 'label' => 'Employee no.', 'required' => true], ['name' => 'full_name', 'label' => 'Full name', 'required' => true],
        ['name' => 'department', 'label' => 'Department', 'type' => 'select', 'options' => $depts, 'required' => true], ['name' => 'designation', 'label' => 'Designation'],
        ['name' => 'user_id', 'label' => 'System login', 'type' => 'select', 'options' => fn() => rows_to_pairs(db()->query("SELECT id, full_name AS name FROM users WHERE role <> 'customer' ORDER BY full_name")->fetchAll())],
        ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => fn() => branch_pairs()], ['name' => 'joined_on', 'label' => 'Joined on', 'type' => 'date'],
        ['name' => 'basic_salary', 'label' => 'Basic salary (monthly)', 'type' => 'number', 'default' => 0], ['name' => 'allowances', 'label' => 'Allowances (monthly)', 'type' => 'number', 'default' => 0],
        ['name' => 'commission_pct', 'label' => 'Commission % of gross profit', 'type' => 'number', 'default' => 0], ['name' => 'monthly_target', 'label' => 'Monthly gross-profit target', 'type' => 'number', 'default' => 0],
        ['name' => 'annual_leave_days', 'label' => 'Annual leave days', 'type' => 'number', 'step' => '1', 'default' => 14], ['name' => 'responsibilities', 'label' => 'Responsibilities', 'type' => 'textarea'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Active', 'resigned' => 'Resigned'], 'default' => 'active', 'required' => true],
    ],
]);
