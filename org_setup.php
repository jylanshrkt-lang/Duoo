<?php
// تجهيز الهيكل التنظيمي: الأقسام التسعة + 40 موظفًا ببياناتهم + حساب مستخدم لكل موظف.
// آمنة للتكرار: لا تحذف شيئًا، وتتخطى أي موظف أو حساب موجود مسبقًا.
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

$role = requireRole([ROLE_ADMIN]);
jylanEnsureEmployeeColumns($c);

$ORG = require __DIR__ . '/lib/org_structure_data.php';

// الأقسام القديمة تُعاد تسميتها بدل إنشاء أقسام مكررة (تبقى أرقامها وسجلاتها كما هي)
$RENAME = [
    'الادارة'  => 'الإدارة العامة',
    'الإدارة'  => 'الإدارة العامة',
    'المالية'  => 'قسم المالية والحسابات',
    'المخزون'  => 'قسم المخازن',
    'المخازن'  => 'قسم المخازن',
];

$msg = ""; $err = ""; $report = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run') {
    $password = (string)($_POST['password'] ?? '');
    $suspendOld = !empty($_POST['suspend_old']);
    if (passwordProblem($password) !== '') {
        $err = passwordProblem($password);
    } else {
        $report = ['depts' => [], 'users' => [], 'skipped' => [], 'renamed' => [], 'suspended' => 0, 'dept_off' => 0];
        $c->begin_transaction();
        try {
            // 1) إعادة تسمية الأقسام القديمة
            foreach ($RENAME as $old => $new) {
                $oldId = (int)dbScalar($c, "SELECT department_id FROM department WHERE department_name = ? LIMIT 1", "s", $old);
                $newId = (int)dbScalar($c, "SELECT department_id FROM department WHERE department_name = ? LIMIT 1", "s", $new);
                if ($oldId > 0 && $newId === 0) {
                    dbExecute($c, "UPDATE department SET department_name = ?, status = 'نشط' WHERE department_id = ?", "si", $new, $oldId);
                    $report['renamed'][] = "$old ← $new";
                }
            }

            // الأسماء والهواتف الموجودة (لتخطي المكرر)
            $names = []; $phones = [];
            $res = $c->query("SELECT full_name, phone FROM employee");
            while ($r = $res->fetch_assoc()) {
                $names[jylanEmployeeName($r['full_name'])] = true;
                $phones[trim((string)$r['phone'])] = true;
            }

            $keepDeptIds = []; $structureEmpIds = [];
            foreach ($ORG as [$key, $deptName, $people]) {
                // 2) القسم
                $deptId = (int)dbScalar($c, "SELECT department_id FROM department WHERE department_name = ? LIMIT 1", "s", $deptName);
                if ($deptId === 0) {
                    dbExecute($c, "INSERT INTO department (department_name, status) VALUES (?, 'نشط')", "s", $deptName);
                    $deptId = (int)$c->insert_id;
                } else {
                    dbExecute($c, "UPDATE department SET status = 'نشط' WHERE department_id = ?", "i", $deptId);
                }
                $keepDeptIds[] = $deptId;
                $added = 0;

                // 3) الموظفون
                foreach ($people as [$job, $roleId, $name, $gender, $nid, $birth, $hire, $qual, $addr, $phone, $username]) {
                    $name = jylanEmployeeName($name);
                    $email = $username . '@jilan.ly';
                    if (isset($names[$name])) {
                        $id = (int)dbScalar($c, "SELECT employee_id FROM employee WHERE full_name = ? LIMIT 1", "s", $name);
                        if ($id) { $structureEmpIds[] = $id; }
                        $report['skipped'][] = "$name (موجود مسبقًا)";
                        continue;
                    }
                    if (isset($phones[$phone])) {
                        $report['skipped'][] = "$name (رقم الهاتف $phone مستخدم)";
                        continue;
                    }
                    dbExecute($c, "INSERT INTO employee (full_name, department_id, job_title, phone, email, status,
                                   gender, national_id, birth_date, hire_date, qualification, address)
                                   VALUES (?, ?, ?, ?, ?, 'نشط', ?, ?, ?, ?, ?, ?)",
                              "sisssssssss", $name, $deptId, $job, $phone, $email, $gender, $nid, $birth, $hire, $qual, $addr);
                    $empId = (int)$c->insert_id;
                    $structureEmpIds[] = $empId;
                    $names[$name] = true; $phones[$phone] = true;
                    $added++;

                    // 4) حساب المستخدم
                    $taken = (int)dbScalar($c, "SELECT COUNT(*) FROM user WHERE username = ?", "s", $username);
                    if ($taken === 0) {
                        $hash = password_hash(loginCanonPassword($password), PASSWORD_DEFAULT);
                        dbExecute($c, "INSERT INTO user (employee_id, role_id, username, password, status) VALUES (?, ?, ?, ?, 'مفعّل')",
                                  "iiss", $empId, $roleId, $username, $hash);
                        $report['users'][] = [$name, $deptName, $job, $username, $roleId];
                    } else {
                        $report['skipped'][] = "حساب $username (اسم المستخدم محجوز)";
                    }
                }
                $report['depts'][] = [$deptName, count($people), $added];
            }

            // 5) اختياري: إيقاف ما هو خارج الهيكل (بدون حذف)
            if ($suspendOld) {
                $keep = implode(',', array_map('intval', $keepDeptIds ?: [0]));
                $emps = implode(',', array_map('intval', $structureEmpIds ?: [0]));
                $c->query("UPDATE department SET status = 'موقوف' WHERE department_id NOT IN ($keep) AND status <> 'موقوف'");
                $report['dept_off'] = $c->affected_rows;
                // أصحاب الحسابات (ومنهم حسابك) لا يُوقفون حتى لا يُقفل الدخول
                $c->query("UPDATE employee SET status = 'موقوف'
                           WHERE employee_id NOT IN ($emps) AND status = 'نشط'
                             AND employee_id NOT IN (SELECT employee_id FROM user)");
                $report['suspended'] = $c->affected_rows;
            }

            $c->commit();
            logAct($c, "تجهيز الهيكل التنظيمي: " . count($report['users']) . " حساب جديد");
            $msg = "تم تجهيز الهيكل التنظيمي.";
            employeeNoSync($c);   // أرقام وظيفية للموظفين الجدد
        } catch (Throwable $e) {
            $c->rollback();
            $report = null;
            $err = opFailedMsg($e);
        }
    }
}

// أسماء الأدوار للعرض
$roleNames = [];
$res = $c->query("SELECT role_id, role_name FROM role");
while ($res && ($r = $res->fetch_assoc())) { $roleNames[(int)$r['role_id']] = $r['role_name']; }

$pageTitle = 'الهيكل التنظيمي';
include 'layout_top.php';
require __DIR__ . '/views/org_setup.php';
