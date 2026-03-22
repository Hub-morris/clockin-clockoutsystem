<?php
session_start();
require 'config.php';

if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Export functionality: CSV and PDF
if(isset($_GET['export'])) {
    $type = $_GET['export'];

    if($role === 'manager') {
        $query = $pdo->query("SELECT t.*, e.name AS employee_name, p.name AS project_name, d.name AS department_name
                        FROM timesheets t
                        JOIN employees e ON t.employee_id = e.id
                        LEFT JOIN projects p ON t.project_id = p.id
                        LEFT JOIN departments d ON p.department_id = d.id");
    } else {
        $stmt = $pdo->prepare("SELECT t.*, p.name AS project_name, d.name AS department_name
                        FROM timesheets t
                        LEFT JOIN projects p ON t.project_id = p.id
                        LEFT JOIN departments d ON p.department_id = d.id
                        WHERE t.employee_id=?");
        $stmt->execute([$user_id]);
        $query = $stmt;
    }

    $timesheets_export = $query->fetchAll(PDO::FETCH_ASSOC);

    if($type === 'csv') {
        $filename = 'timesheets_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        $output = fopen('php://output', 'w');
        $headers = ['Date','Employee','Project','Department','Clock In','Clock Out','Hours','Status'];
        fputcsv($output, $headers);

        foreach($timesheets_export as $row) {
            $employee = $row['employee_name'] ?? '';
            $line = [
                $row['date'],
                $employee,
                $row['project_name'] ?? '',
                $row['department_name'] ?? '',
                $row['clock_in'] ?? '',
                $row['clock_out'] ?? '',
                isset($row['hours_worked']) ? number_format($row['hours_worked'],2) : '',
                $row['status'] ?? ''
            ];
            fputcsv($output, $line);
        }

        fclose($output);
        exit;
    }

    if($type === 'pdf') {
        if(class_exists('FPDF')) {
            require_once('fpdf.php');
            $pdf = new FPDF();
            $pdf->AddPage();
            $pdf->SetFont('Arial','B',14);
            $pdf->Cell(0,10,'Timesheet Export',0,1,'C');
            $pdf->Ln(5);
            $pdf->SetFont('Arial','B',10);
            $pdf->Cell(30,7,'Date',1);
            if($role === 'manager') $pdf->Cell(35,7,'Employee',1);
            $pdf->Cell(40,7,'Project',1);
            $pdf->Cell(30,7,'Department',1);
            $pdf->Cell(20,7,'In',1);
            $pdf->Cell(20,7,'Out',1);
            $pdf->Cell(15,7,'Hrs',1);
            $pdf->Cell(20,7,'Status',1);
            $pdf->Ln();

            $pdf->SetFont('Arial','',10);
            foreach($timesheets_export as $row) {
                $pdf->Cell(30,7,$row['date'] ?? '',1);
                if($role === 'manager') $pdf->Cell(35,7,$row['employee_name'] ?? '',1);
                $pdf->Cell(40,7,substr($row['project_name'] ?? '',0,15),1);
                $pdf->Cell(30,7,substr($row['department_name'] ?? '',0,15),1);
                $pdf->Cell(20,7,$row['clock_in'] ?? '',1);
                $pdf->Cell(20,7,$row['clock_out'] ?? '',1);
                $pdf->Cell(15,7,isset($row['hours_worked']) ? number_format($row['hours_worked'],2):'',1);
                $pdf->Cell(20,7,$row['status'] ?? '',1);
                $pdf->Ln();
            }

            $pdf->Output('D', 'timesheets_' . date('Ymd_His') . '.pdf');
            exit;
        } else {
            // FPDF library is not installed
            header('Content-Type: text/html; charset=utf-8');
            echo '<h1>PDF export unavailable</h1>';
            echo '<p>Install FPDF library (fpdf.php) in project root to enable PDF export.</p>';
            echo '<p><a href="dashboard.php">Back to dashboard</a></p>';
            exit;
        }
    }
}


// Fetch user info
$stmt = $pdo->prepare("SELECT name FROM employees WHERE id=?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Fetch all projects for clock-in dropdown
$projects = $pdo->query("SELECT p.id, p.name, d.name AS department 
                         FROM projects p 
                         LEFT JOIN departments d ON p.department_id = d.id")->fetchAll();

// Clock-in/out logic
$today = date('Y-m-d');
$current_timesheet = $pdo->prepare("SELECT * FROM timesheets WHERE employee_id=? AND date=? AND clock_out IS NULL LIMIT 1");
$current_timesheet->execute([$user_id, $today]);
$current_timesheet = $current_timesheet->fetch();

$error_message = '';
$success_message = '';

if(isset($_POST['clock_in'])) {
    if($current_timesheet) {
        $error_message = 'You are already clocked in for today.';
    } else {
        $project_id = $_POST['project_id'] ?? null;
        $clock_in_time = date('H:i:s');
        $stmt = $pdo->prepare("INSERT INTO timesheets (employee_id, project_id, date, clock_in, status) VALUES (?, ?, ?, ?, 'in_progress')");
        $stmt->execute([$user_id, $project_id, $today, $clock_in_time]);
        header('Location: dashboard.php');
        exit;
    }
}

if(isset($_POST['clock_out'])) {
    if(!$current_timesheet) {
        $error_message = 'No active clock-in found for today.';
    } else {
        $clock_in_ts = strtotime($current_timesheet['clock_in']);
        $clock_out_ts = time();

        if ($clock_out_ts < $clock_in_ts) {
            $error_message = 'Clock-out time cannot be earlier than clock-in time.';
        } else {
            $hours_worked = ($clock_out_ts - $clock_in_ts) / 3600;
            if ($hours_worked > 24) {
                $hours_worked = 24;
            }

            $update = $pdo->prepare("UPDATE timesheets SET clock_out=?, hours_worked=?, status='pending' WHERE id=?");
            $update->execute([date('H:i:s', $clock_out_ts), $hours_worked, $current_timesheet['id']]);

            header('Location: dashboard.php');
            exit;
        }
    }
}

// Fetch employee timesheets
$timesheets = $pdo->prepare("SELECT t.*, p.name AS project_name, d.name AS department_name
                             FROM timesheets t
                             LEFT JOIN projects p ON t.project_id = p.id
                             LEFT JOIN departments d ON p.department_id = d.id
                             WHERE t.employee_id=? ORDER BY t.date DESC");
$timesheets->execute([$user_id]);
$timesheets = $timesheets->fetchAll();

// Manager-specific default values to avoid undefined variable warnings
$pending = [];
$weekly_summary = [];
$week_start = date('Y-m-d', strtotime('monday this week'));
$week_end = date('Y-m-d', strtotime('sunday this week'));

if ($role === 'manager') {
    $pending = $pdo->query("SELECT t.id, e.name AS employee_name, t.date, t.hours_worked, p.name AS project_name, d.name AS department_name
                            FROM timesheets t
                            JOIN employees e ON t.employee_id = e.id
                            LEFT JOIN projects p ON t.project_id = p.id
                            LEFT JOIN departments d ON p.department_id = d.id
                            WHERE t.status='pending'")->fetchAll();

    $weekly = $pdo->prepare("SELECT e.name, SUM(t.hours_worked) AS total_hours
                             FROM timesheets t
                             JOIN employees e ON t.employee_id = e.id
                             WHERE t.date BETWEEN ? AND ? AND t.status='approved'
                             GROUP BY t.employee_id");
    $weekly->execute([$week_start, $week_end]);
    $weekly_summary = $weekly->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }
        .header h2 {
            color: #4a5568;
            font-weight: 500;
        }
        .logout-btn {
            background: #e53e3e;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            transition: background 0.3s;
        }
        .logout-btn:hover {
            background: #c53030;
        }
        .section {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }
        .section h3 {
            color: #2d3748;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .clock-form {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        .clock-form label {
            font-weight: 500;
            color: #4a5568;
        }
        .clock-form select {
            padding: 10px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 16px;
            min-width: 200px;
        }
        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            font-size: 16px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        .btn-success {
            background: linear-gradient(135deg, #48bb78 0%, #38a169 100%);
        }
        .btn-success:hover {
            box-shadow: 0 4px 12px rgba(72, 187, 120, 0.4);
        }
        .btn-danger {
            background: linear-gradient(135deg, #f56565 0%, #e53e3e 100%);
        }
        .btn-danger:hover {
            box-shadow: 0 4px 12px rgba(245, 101, 101, 0.4);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        th {
            background: #f7fafc;
            font-weight: 600;
            color: #2d3748;
        }
        tr:hover {
            background: #f7fafc;
        }
        .action-links a {
            color: #3182ce;
            text-decoration: none;
            margin-right: 10px;
            font-weight: 500;
        }
        .action-links a:hover {
            text-decoration: underline;
        }
        .status-approved {
            color: #38a169;
            font-weight: 600;
        }
        .status-pending {
            color: #d69e2e;
            font-weight: 600;
        }
        .status-rejected {
            color: #e53e3e;
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            .clock-form {
                flex-direction: column;
                align-items: stretch;
            }
            .clock-form select {
                min-width: auto;
            }
            table {
                font-size: 14px;
            }
            th, td {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h2>Welcome, <?= htmlspecialchars($user['name']) ?> (<?= $role ?>)</h2>
        <form method="post" action="logout.php">
            <button type="submit" class="logout-btn">Logout</button>
        </form>
    </div>

    <div class="section">
        <h3>Clock In/Out</h3>
        <?php if($error_message): ?>
            <div style="color:#e53e3e; margin-bottom:10px;"><?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>
        <?php if($success_message): ?>
            <div style="color:#38a169; margin-bottom:10px;"><?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>
        <form method="post" class="clock-form">
            <label for="project_id">Select Project:</label>
            <select name="project_id" id="project_id">
                <?php foreach($projects as $p): ?>
                    <option value="<?= $p['id'] ?>"><?= $p['name'] ?> (<?= $p['department'] ?>)</option>
                <?php endforeach; ?>
            </select>
            <button name="clock_in" class="btn btn-success" <?= $current_timesheet ? 'disabled' : '' ?>>Clock In</button>
            <button name="clock_out" class="btn btn-danger" <?= $current_timesheet ? '' : 'disabled' ?>>Clock Out</button>
            <a href="?export=csv" class="btn" style="background:#2d3748;">Export CSV</a>
            <a href="?export=pdf" class="btn" style="background:#4a5568;">Export PDF</a>
        </form>
        <?php if ($current_timesheet): ?>
            <p style="margin-top:12px; font-size: 0.95rem; color:#4a5568;">Currently clocked in at <?= htmlspecialchars($current_timesheet['clock_in']) ?> (today).</p>
        <?php endif; ?>
    </div>

    <div class="section">
        <h3>My Timesheets</h3>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Project</th>
                    <th>Department</th>
                    <th>Clock In</th>
                    <th>Clock Out</th>
                    <th>Hours</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($timesheets as $t): ?>
                <tr>
                    <td><?= $t['date'] ?></td>
                    <td><?= $t['project_name'] ?></td>
                    <td><?= $t['department_name'] ?></td>
                    <td><?= $t['clock_in'] ?></td>
                    <td><?= $t['clock_out'] ?></td>
                    <td><?= number_format($t['hours_worked'],2) ?></td>
                    <td class="status-<?= strtolower($t['status']) ?>"><?= $t['status'] ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if($role=='manager'): ?>
    <div class="section">
        <h3>Pending Approvals</h3>
        <table>
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Date</th>
                    <th>Project</th>
                    <th>Department</th>
                    <th>Hours</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($pending as $p): ?>
                <tr>
                    <td><?= $p['employee_name'] ?></td>
                    <td><?= $p['date'] ?></td>
                    <td><?= $p['project_name'] ?></td>
                    <td><?= $p['department_name'] ?></td>
                    <td><?= number_format($p['hours_worked'],2) ?></td>
                    <td class="action-links">
                        <a href="approve.php?id=<?= $p['id'] ?>&action=approve">Approve</a> |
                        <a href="approve.php?id=<?= $p['id'] ?>&action=reject">Reject</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="section">
        <h3>Weekly Summary (Total Hours per Employee)</h3>
        <table>
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Total Hours (<?= $week_start ?> - <?= $week_end ?>)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($weekly_summary as $w): ?>
                <tr>
                    <td><?= $w['name'] ?></td>
                    <td><?= number_format($w['total_hours'],2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
</body>
</html>