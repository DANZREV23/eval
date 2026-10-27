<?php
/**
 * api/send_agent_scorecard_email.php - Asynchronous Dompdf Landscape & PHPMailer Pipeline
 */

// 1. Force error visibility for diagnostic tracking
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);
// ini_set('memory_limit', '512M');

session_start();
require_once '../config/db.php';
require_once '../classes/SystemController.php';

// Include PHPMailer Dependencies 
require '../phpmailer/Exception.php';
require '../phpmailer/PHPMailer.php';
require '../phpmailer/SMTP.php';

// Include Dompdf Dependencies
require '../dompdf/vendor/autoload.php'; 
use Dompdf\Dompdf;
use Dompdf\Options;

$app = new SystemController($conn);

// 2. Access Guard Check: Ensure only logged-in HR users can access this execution pipeline
if (!isset($_SESSION['auth_user']) || $_SESSION['auth_user']['role'] !== 'HR') {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized Access. Administrative validation failed.']);
    exit;
}

// 3. Request Method Verification
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed. Expected a secure POST request.']);
    exit;
}

// Ensure the response header is sent cleanly before any output operations run
header('Content-Type: application/json');

// Extract parameters from POST block data bindings payload
$agentId = $_POST['agent_id'] ?? null;
$year = $_POST['eval_year'] ?? date('Y');
$dueType = $_POST['due_type'] ?? null;

if (!$agentId || !$app->canViewAgent($conn, $agentId)) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access or invalid agent specification.']);
    exit;
}

// Helper function to safely isolate floats
function parseFloat($val)
{
    return is_numeric($val) ? (float)$val : 0;
}

// Fetch dynamic evaluation layout parameters records
$performance = $app->getWeightedPerformance($conn, $agentId, $year, $dueType);
$result = $app->getPerformanceSummary($conn, $agentId, $year, $dueType);
$agentInfo = $app->getUserById($conn, $agentId);

$clientScore     = parseFloat($performance['breakdown']['Client'] ?? 0);
$supervisorScore = parseFloat($performance['breakdown']['Supervisor'] ?? 0);
$hrScore         = parseFloat($performance['breakdown']['HR'] ?? 0);
$totalWeighted   = parseFloat($performance['total'] ?? 0);

$agentName  = $agentInfo ? $agentInfo['name'] : 'Employee';
$agentEmail = $agentInfo ? $agentInfo['email'] : null;

if (!$agentEmail) {
    echo json_encode(['success' => false, 'message' => 'The system could not detect a valid email address bound to this employee profile.']);
    exit;
}

// Unpack recordsets into readable associative mapping arrays
$groupedData = [];
$hrEntries = [];
$comments = $performance['comments'] ?? [];
 
while ($row = $result->fetch_assoc()) {
    if ($row['evaluator_role'] === 'HR') {
        $hrEntries[] = $row;
    }
    $groupedData[$row['evaluator_name']][] = $row;
}

// Extract HR Subsets metrics
// Extract HR Subsets metrics
$hrAttendanceRows = array_filter($hrEntries, function ($r) { return strpos(strtolower($r['category'] ?? ''), 'attendance') !== false; });
$hrConductRows    = array_filter($hrEntries, function ($r) { return strpos(strtolower($r['category'] ?? ''), 'conduct') !== false; });

// 🔥 FIXED: Instead of mathematically averaging individual rows, pull the pre-computed single overall score
if (count($hrAttendanceRows) > 0) {
    // Reset keys to grab the first element safely
    $firstAttendanceRow = reset($hrAttendanceRows);
    
    // Read your new column from the query row data result set, falling back to the native calculation if empty
    $attendanceOverallScore = $firstAttendanceRow['attendance_total_weighted_score'] ?? null;
    
    if ($attendanceOverallScore !== null) {
        $calculatedAttendanceSummary = number_format(parseFloat($attendanceOverallScore), 2);
    } else {
        // Fallback to traditional uniform mathematical average if database column fails
        $calculatedAttendanceSummary = number_format(array_sum(array_column($hrAttendanceRows, 'score')) / count($hrAttendanceRows), 2);
    }
} else {
    $calculatedAttendanceSummary = "0.00";
}

$conductCount = count($hrConductRows);
// $conductSummaryScore = $conductCount > 0 ? number_format(array_sum(array_column($hrConductRows, 'score')) / $conductCount, 2) : "100.00";
$conductSummaryScore = $conductCount > 0 ? number_format(array_sum(array_column($hrConductRows, 'evaluation_rating_score')) / $conductCount, 2) : "100.00";

$attendanceData = null;
if (!empty($agentId)) {
    $attendanceData = $app->getAgentAttendanceAssessment($conn, $agentId, $dueType);
}

// -------------------------------------------------------------
// PART 1: BUFFERING LANDSCAPE HTML FOR THE DETAILED SCORECARD PDF
// -------------------------------------------------------------
ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Detailed Performance Scorecard</title>
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #1e293b;
            font-size: 10px;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        .sheet-wrapper {
            page-break-inside: avoid;
            margin-bottom: 25px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
        }
        .sheet-header-banner {
            background: #1e293b;
            color: #ffffff;
            padding: 10px 15px;
            font-weight: bold;
            font-size: 12px;
            letter-spacing: 1px;
            text-align: center;
            text-transform: uppercase;
        }
        .profile-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .profile-table td {
            border: 1px solid #000000;
            padding: 6px 10px;
            font-size: 9px;
            font-weight: bold;
            background: #f8fafc;
        }
        .profile-table td.val {
            background: #ffffff;
            font-weight: normal;
        }
        .matrix-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .matrix-table th {
            background: #f1f5f9;
            color: #334155;
            padding: 6px 10px;
            font-weight: bold;
            font-size: 9px;
            text-transform: uppercase;
            border: 1px solid #000000;
        }
        .matrix-table td {
            padding: 6px 10px;
            border: 1px solid #000000;
            vertical-align: top;
        }
        .bg-summary-row {
            background: #0f172a;
            color: #ffffff;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9px;
        }
        .bg-rating-yellow {
            background: #fbbf24;
            color: #0f172a;
            font-weight: bold;
            font-size: 12px;
            text-align: center;
        }
        .bg-na-row {
            background: #ffedd5;
            color: #9a3412;
        }
        .comments-box {
            border: 1px solid #000000;
            background: #f8fafc;
            padding: 8px;
            margin-top: 10px;
        }
        .comments-title {
            font-size: 8px;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
        }
        .comments-content {
            font-style: italic;
            color: #334155;
            font-size: 10px;
            line-height: 1.4;
        }
        .final-grade-card {
            border: 2px solid #fbbf24;
            background: #fffbeb;
            padding: 12px;
            margin-top: 15px;
        }
        .final-badge {
            font-size: 20px;
            font-weight: 900;
            color: #0f172a;
            text-align: center;
            background: #fbbf24;
            padding: 8px;
            border-radius: 4px;
        }
        .layout-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .layout-table td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .signature-block {
            border: 1px dashed #cbd5e1;
            background: #fafafa;
            padding: 12px;
            margin-top: 20px;
            font-size: 9px;
            font-weight: bold;
            color: #64748b;
        }
        /* ========================================================================= */
        /* NEW STRUCTURAL ATTACHMENT: RUNNING PDF FOOTER RULES                       */
        /* ========================================================================= */
        .pdf-running-footer {
            position: fixed;
            bottom: -45px;
            left: 0px;
            right: 0px;
            height: 30px;
            border-top: 1px solid #cbd5e1;
            padding-top: 6px;
            font-family: Arial, sans-serif;
            font-size: 8px;
            color: #64748b;
            width: 100%;
        }
        .pdf-running-footer table {
            width: 100%;
            border-collapse: collapse;
        }
        .pdf-running-footer td {
            border: none !important;
            background: none !important;
            padding: 0 !important;
        }
        .page-counter:after {
            content: counter(page);
        }
    </style>
</head>
<body>
    <div class="pdf-running-footer">
        <table>
            <tr>
                <td style="text-align: left; font-weight: bold; text-transform: uppercase;">Confidential Performance Review Sheet</td>
                <td style="text-align: center; color: #94a3b8;">Generated on: <?= date("F d, Y") ?> ~ &copy; <?= date("Y") ?> ESPC Evaluation System ~</td>
                <td style="text-align: right; font-weight: bold;">Page <span class="page-counter"></span></td>
            </tr>
        </table>
    </div>
    <?php if($agentInfo === null || $agentInfo['status'] === 'deleted'): ?>
        <div style='padding: 15px; background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; text-align: center; font-weight: bold; margin-bottom: 15px;'>
            This employee record has been marked as deleted. The evaluation data is retained for historical reference but the employee is no longer active in the system.
        </div>
    <?php endif; ?>

    <?php

    $client_final_score = 0;
    $calculated_total_score = 0;    
    $client_names = [];
    foreach ($groupedData as $evaluatorName => $entries):
        $evaluatorRole = $entries[0]['evaluator_role'];
        $client_final_score = $entries[0]['client_final_score'];
        $calculated_total_score = $entries[0]['calculated_total_score'];
        $role_comment = $entries[0]['comments'];

        if ($evaluatorRole === 'HR') continue;

        if ($evaluatorRole === 'Client') {
            $client_names[] = $entries[0]['evaluator_name'];
            $clientNamesStr = implode(', ', array_unique(array_filter(array_map(fn($n) => trim((string)$n, " \t\n\r\0\x0B,"), $client_names))));
        }

        $createdAt = date("M d, Y", strtotime($entries[0]['created_at']));
        $competenciesRows = [];
        $taskSpecificRows = [];
        $compTotal = 0; $compCount = 0;
        $taskTotal = 0; $taskCount = 0;

        foreach ($entries as $row) {
            if (isset($row['category']) && (strpos(strtolower($row['category']), 'task') !== false || strpos(strtolower($row['category']), 'specific') !== false)) {
                $taskSpecificRows[] = $row;
                if ($row['score'] !== 'NA' && $row['score'] !== 'N/A') {
                    $taskTotal += (float)$row['score'];
                    $taskCount++;
                }
            } else {
                $competenciesRows[] = $row;
                if ($row['score'] !== 'NA' && $row['score'] !== 'N/A') {
                    $compTotal += (float)$row['score'];
                    $compCount++;
                }
            }
        }

        $compAvg = $compCount > 0 ? number_format($compTotal / $compCount, 2) : '---';
        $taskAvg = $taskCount > 0 ? number_format($taskTotal / $taskCount, 2) : '---';
        $roleRatingValue = ($evaluatorRole === 'Client') ? $client_final_score : $supervisorScore;
    ?>
        <div class="sheet-wrapper">
            <div class="sheet-header-banner"><?= $evaluatorRole === "Supervisor" ? "AGENT " : "" ?><?= strtoupper($evaluatorRole) ?>'S REVIEW</div>

            <div style="padding: 12px;">
                <table class="profile-table">
                    <tr>
                        <td width="15%">Name:</td>
                        <td width="35%" class="val"><?= htmlspecialchars($agentInfo['name']) ?></td>
                        <td width="15%">Client:</td>
                        <td width="35%" class="val">
                            <?php if($evaluatorRole === 'Supervisor' && !empty($clientNamesStr)): ?>
                                <?= htmlspecialchars($clientNamesStr) ?>
                            <?php else: ?>
                                <?= htmlspecialchars($entries[0]['evaluator_name'] ?? '---') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>Position:</td>
                        <td class="val"><?= htmlspecialchars($agentInfo['position'] ?? '---') ?></td>
                        <td>Period:</td>
                        <td class="val" style="border: 1px solid #000;">
                            <?= (!empty($agentInfo['period_start_date']) && $agentInfo['period_start_date'] !== '---') ? date("M Y", strtotime($agentInfo['period_start_date'])) : '---' ?>
                            -
                            <?= (!empty($agentInfo['period_end_date']) && $agentInfo['period_end_date'] !== '---') ? date("M Y", strtotime($agentInfo['period_end_date'])) : '---' ?>
                        </td>
                    </tr>
                    <tr>
                        <td>Date Hired:</td>
                        <td class="val" colspan="3"><?= !empty($agentInfo['date_hired']) ? date("M d, Y", strtotime($agentInfo['date_hired'])) : '---' ?></td>
                    </tr>
                </table>

                <table class="matrix-table">
                    <thead>
                        <tr>
                            <th width="25%">Competencies</th>
                            <th width="60%">Details / Description Criteria</th>
                            <th width="15%" style="text-align: center;">Rating</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($competenciesRows as $row):
                            $isNa = ($row['score'] === 'NA' || $row['score'] === 'N/A'); ?>
                            <tr class="<?= $isNa ? 'bg-na-row' : '' ?>">
                                <td style="text-align: left; font-weight: bold; text-transform: uppercase; font-size: 9px;"><?= $row['question_text'] ?></td>
                                <td style="text-align: left; color: #475569;"><?= rtrim(str_replace('.,', '. <br>', $row['question_desc'] ?: 'Core operational execution parameter metrics tracking.'), ',') ?></td>
                                <td style="text-align: center; font-weight: bold; font-size: 11px;"><?= $row['score'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="bg-summary-row">
                            <td colspan="2" style="text-align: right; padding: 8px;">Key Competencies Summary:</td>
                            <td style="text-align: center; background: #4f46e5; color: #ffffff; font-size: 10px;"><?= $compAvg ?></td>
                        </tr>
                    </tbody>
                </table>

                <?php if ($evaluatorRole === 'Client'): ?>
                    <table class="layout-table">
                        <tr>
                            <td width="55%">
                                <table class="matrix-table">
                                    <thead>
                                        <tr>
                                            <th width="80%">Agent's Task Specifics Assessment</th>
                                            <th width="20%" style="text-align: center;">Rating</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($taskSpecificRows as $row): ?>
                                            <tr class="<?= $row['is_na'] ? 'bg-na-row' : '' ?>">
                                                <td style="padding: 5px 10px; font-weight: bold; color: #334155; border: 1px solid #64748b;"><?= $row['question_text'] ?></td>
                                                <td style="padding: 5px 10px; text-align: center; font-weight: bold; border: 1px solid #64748b;"><?= $row['score'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr class="bg-summary-row" style="background: #e2e8f0; color: #1e293b;">
                                            <td style="padding: 5px 10px; text-align: right; font-weight: bold; border: 1px solid #64748b;">Specific Task Assessment Rating:</td>
                                            <td style="padding: 5px 10px; text-align: center; font-weight: bold; background: #cbd5e1; border: 1px solid #64748b;"><?= $taskAvg ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </td>
                            <td width="5%">&nbsp;</td>
                            <td width="40%">
                                <table class="matrix-table">
                                    <tr>
                                        <td style="font-weight: bold; font-size: 8px; color: #64748b;">Key Competencies Score:</td>
                                        <td style="text-align: right; font-weight: bold;"><?= $compAvg ?></td>
                                    </tr>
                                    <tr>
                                        <td style="font-weight: bold; font-size: 8px; color: #64748b;">Specific Task Score:</td>
                                        <td style="text-align: right; font-weight: bold;"><?= $taskAvg ?></td>
                                    </tr>
                                    <tr>
                                        <td colspan="2" class="bg-rating-yellow" style="padding: 10px; border-top: 2px solid #cbd5e1;">
                                            <div style="font-size: 8px; font-weight: bold; letter-spacing: 0.5px; margin-bottom: 2px;">CLIENT REVIEW RATING</div>
                                            <strong><?= $calculated_total_score > 0 ? number_format($calculated_total_score, 2) : '---' ?></strong>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                <?php else: ?>
                    <table class="layout-table">
                        <tr>
                            <td width="60%">&nbsp;</td>
                            <td width="40%">
                                <table class="matrix-table">
                                    <tr>
                                        <td colspan="2" class="bg-rating-yellow" style="padding: 10px; border-top: 2px solid #cbd5e1;">
                                            <div style="font-size: 8px; font-weight: bold; letter-spacing: 0.5px; margin-bottom: 2px;">AGENT SUPERVISOR REVIEW RATING</div>
                                            <strong><?= $roleRatingValue > 0 ? number_format($roleRatingValue, 2) : '---' ?></strong>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                <?php endif; ?>

                <div class="comments-box">
                    <div class="comments-title">Evaluator Comments / Supplementary Information</div>
                    <div class="comments-content">
                        <?= isset($role_comment) ? '"' . htmlspecialchars($role_comment) . '"' : 'No formal summary remarks logged.' ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="sheet-wrapper" style="page-break-before: always;">
        <div class="sheet-header-banner">FINAL GRADE SHEET</div>

        <div style="padding: 12px;">
            <div style="margin-bottom: 15px;">
                <div style="background: #e2e8f0; text-align: center; padding: 4px; font-weight: bold; font-size: 9px; border: 1px solid #cbd5e1; border-bottom: none;">ATTENDANCE ASSESSMENT</div>
                <?php 
                    $startDateFormatted = date("M d, Y", strtotime($attendanceData['covered_start_date']));
                    $endDateFormatted = date("M d, Y", strtotime($attendanceData['covered_end_date']));
                    $matrix = $attendanceData['matrix'];
                    $totalMonths = (int)$attendanceData['total_months_span'];
                    $colSpanVal = $totalMonths + 2;
                ?>
                <table class="matrix-table" style="font-size: 9px;">
                    <thead>
                        <tr>
                            <th rowspan="2" style="text-align: left; vertical-align: middle;">AREAS</th>
                            <th rowspan="2" style="text-align: center; vertical-align: middle;">WEIGHT</th>
                            <th colspan="<?= $totalMonths ?>" style="text-align: center; padding: 2px;">MONTHS</th>
                            <th rowspan="2" style="text-align: center; vertical-align: middle; background: #e2e8f0;">RATING</th>
                        </tr>
                        <tr>
                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                <th style='padding: 2px; text-align: center; font-size: 8px;'><?= $m ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight: bold;">Tardiness</td>
                            <td style="text-align: center; color: #475569; font-weight: bold;">30%</td>
                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                <td style='text-align: center; color:#94a3b8;'><?= $matrix['tardiness'][$m] ?></td>
                            <?php endfor; ?>
                            <td style="text-align: center; font-weight: bold; font-size: 11px;"><?= $attendanceData['lateness_score'] ?></td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold;">Absences</td>
                            <td style="text-align: center; color: #475569; font-weight: bold;">50%</td>
                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                <td style='text-align: center; color:#94a3b8;'><?= $matrix['absences'][$m] ?></td>
                            <?php endfor; ?>
                            <td style="text-align: center; font-weight: bold; font-size: 11px;"><?= $attendanceData['absence_score'] ?></td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold;">Half Day</td>
                            <td style="text-align: center; color: #475569; font-weight: bold;">10%</td>
                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                <td style='text-align: center; color:#94a3b8;'><?= $matrix['half_day'][$m] ?></td>
                            <?php endfor; ?>
                            <td style="text-align: center; font-weight: bold; font-size: 11px;"><?= $attendanceData['half_day_score'] ?></td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold;">Undertime</td>
                            <td style="text-align: center; color: #475569; font-weight: bold;">10%</td>
                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                <td style='text-align: center; color:#94a3b8;'><?= $matrix['undertime'][$m] ?></td>
                            <?php endfor; ?>
                            <td style="text-align: center; font-weight: bold; font-size: 11px;"><?= $attendanceData['undertime_score'] ?></td>
                        </tr>
                        <tr class="bg-summary-row">
                            <td colspan="<?= $totalMonths + 2 ?>" style="text-align: right; padding: 6px;">ATTENDANCE RATING SUMMARY:</td>
                            <td style="text-align: center; font-weight: bold; font-size: 11px;background: #4f46e5;"><?= number_format($attendanceData['attendance_rating'], 2) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <table class="layout-table" style="margin-bottom: 15px;">
                <tr>
                    <td width="55%">
                        <div style="background: #e2e8f0; text-align: center; padding: 4px; font-weight: bold; font-size: 9px; border: 1px solid #cbd5e1; border-bottom: none;">WORKPLACE CONDUCT ASSESSMENT</div>
                        <table class="matrix-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">AREA</th>
                                    <th style="text-align: center;">FREQUENCY</th>
                                    <th style="text-align: center;">D.A. ISSUED</th>
                                    <th style="text-align: center; background: #f1f5f9; color: #334155;">RATING</th>
                                </tr>
                            </thead>
                            <tbody style="font-weight: bold;">
                                <?php
                                $idx = 0;
                                foreach ($hrConductRows as $row): ?>
                                    <tr class="<?= $row['is_na'] ? 'bg-na-row' : '' ?>">
                                        <td style="padding: 5px 10px; border: 1px solid #64748b;"><?= htmlspecialchars($row['question_text']) ?></td>
                                        <td style="padding: 5px 10px; text-align: center; color: #475569; font-weight: normal; border: 1px solid #64748b;"><?= $row['score'] ?></td>
                                        <td style="padding: 5px 10px; text-align: center; color: #94a3b8; font-weight: normal; border: 1px solid #64748b;"><?= htmlspecialchars($row['feedback']) ?></td>
                                        <?php if ($idx === 0): ?>
                                            <td rowspan="<?= $conductCount ?>" style="text-align: center; vertical-align: middle; background: #ffffff; font-size: 11px; font-weight: bold; border: 1px solid #64748b;">
                                                <?= $conductSummaryScore ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php $idx++; endforeach; ?>
                            </tbody>
                        </table>
                    </td>
                    <td width="5%">&nbsp;</td>
                    <td width="40%">
                        <table class="matrix-table" style="margin-top: 15px;">
                            <tr>
                                <td style="font-weight: bold; font-size: 8px; color: #64748b;">ATTENDANCE ASSESSMENT SCORE:</td>
                                <td style="text-align: right; font-weight: bold;"><?= $calculatedAttendanceSummary ?></td>
                            </tr>
                            <tr>
                                <td style="font-weight: bold; font-size: 8px; color: #64748b; border-bottom: 2px solid #cbd5e1;">WORKPLACE CONDUCT ASSES SCORE:</td>
                                <td style="text-align: right; font-weight: bold; border-bottom: 2px solid #cbd5e1;"><?= $conductSummaryScore ?></td>
                            </tr>
                            <tr>
                                <td colspan="2" class="bg-rating-yellow" style="padding: 10px;">
                                    <div style="font-size: 8px; font-weight: bold; letter-spacing: 0.5px; margin-bottom: 2px;">HR REVIEW RATING</div>
                                    <strong><?= ($calculatedAttendanceSummary > 0 && $conductSummaryScore > 0)  ? number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2) : '---' ?></strong>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <div class="final-grade-card">
                <div style="font-size: 12px; font-weight: bold; color: #0f172a; border: 2px solid #fbbf24; padding: 4px; margin-bottom: 5px; text-transform: uppercase; text-align: center; letter-spacing: 0.5px;">FINAL GRADE</div>
                <table class="layout-table">
                    <tr>
                        <td width="70%" style="font-weight: bold; color: #334155; line-height: 1.8;">
                            <div style="border-bottom: 1px solid #fde68a;">CLIENT REVIEW RATING (40%): <span style="float: right; font-weight: 900;"><?= $client_final_score > 0 ? number_format($client_final_score, 2) : '---' ?></span></div>
                            <div style="border-bottom: 1px solid #fde68a;">AGENT SUPERVISOR REVIEW RATING (20%): <span style="float: right; font-weight: 900;"><?= $supervisorScore > 0 ? number_format($supervisorScore, 2) : '---' ?></span></div>
                            <div style="border-bottom: 1px solid #fde68a;">HR REVIEW RATING (40%): <span style="float: right; font-weight: 900;"><?= ($calculatedAttendanceSummary > 0 && $conductSummaryScore > 0)  ? number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2) : '---' ?></span></div>
                        </td>
                        <td width="5%">&nbsp;</td>
                        <td width="25%">
                            <div class="final-badge">
                                <div style="font-size: 8px; font-weight: bold; color: #78350f; letter-spacing: 0.5px; margin-bottom: 2px;">FINAL GRADE</div>
                                <?php
                                    $finalScoreCard = ($client_final_score * 0.4) + ($supervisorScore * 0.2) + (($conductSummaryScore + $calculatedAttendanceSummary) / 2 * 0.4);
                                    $hrTotalWeighted = number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2);
                                    $finalWeighted = $totalWeighted + $hrTotalWeighted * 0.4; // Assuming HR contributes 40% to the final grade
                                ?>
                                <strong><?= $finalScoreCard > 0 ? number_format($finalScoreCard, 2) : '---' ?></strong>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="signature-block">
                <table class="layout-table" style="color: #475569;">
                    <tr>
                        <td width="45%" style="border-bottom: 1px solid #cbd5e1; padding-bottom: 20px;">AS' Name & Signature: <strong><?= htmlspecialchars(strtoupper($agentInfo['supervisor_name'] ?? '---')) ?></strong></td>
                        <td width="10%">&nbsp;</td>
                        <td width="45%" style="border-bottom: 1px solid #cbd5e1; padding-bottom: 20px;">Employee's Name & Signature: <strong><?= htmlspecialchars(strtoupper($agentInfo['name'] ?? '---')) ?></strong></td>
                    </tr>
                    <tr>
                        <td colspan="3" style="height: 10px;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="border-bottom: 1px solid #cbd5e1; padding-bottom: 20px;">HR's Name & Signature: <strong><?= htmlspecialchars(strtoupper($agentInfo['hr_name'] ?? '---')) ?></strong></td>
                        <td>&nbsp;</td>
                        <td style="border-bottom: 1px solid #cbd5e1; padding-bottom: 20px; vertical-align: bottom;">Date Released: <span style="color:#0f172a; font-weight:900; margin-left:10px;"><?= strtoupper(date("F d, Y")) ?></span></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
<?php
$html = ob_get_clean();

// -------------------------------------------------------------
// PART 2: INITIALIZE DOMPDF (LEGAL + LANDSCAPE ORIENTATION MATRIX)
// -------------------------------------------------------------
try {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true); 

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);

    // FIXED FORM FACTOR: Set explicitly to Legal Size Landscape orientation parameters
    $dompdf->setPaper('Legal', 'landscape');
    $dompdf->render();

    // Capture output payload binary stream
    $pdfBinaryPayload = $dompdf->output();
} catch (\Exception $pdfErr) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Dompdf processing failure: ' . $pdfErr->getMessage()]);
    exit;
}

// -------------------------------------------------------------
// PART 3: PHPMailer TRANSMISSION CONTEXT SCHEMATICS
// -------------------------------------------------------------
try {
    $systemAppUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI'], 2);

    // Instantiate PHPMailer via the newly created reusable factory method
    $mail = $app->getMailer();

    $mail->Subject = "Official Evaluation Report Released: " . $agentName;

    // ATTACH THE FRESHLY GENERATED DOMPDF RAW BUFFER STREAM BINARY ATTACHMENT
    $fileName = "Evaluation_Report_" . str_replace(' ', '_', $agentName) . "_{$year}.pdf";
    $mail->addStringAttachment($pdfBinaryPayload, $fileName, 'base64', 'application/pdf');

    $hrTotalWeighted = number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2);
    $finalWeighted = $totalWeighted + ($hrTotalWeighted * 0.4); // Assuming HR contributes 40% to the final grade

    // 2. GENERATE SECURE TOKEN & DYNAMIC CONFIRMATION LINK
    $token = bin2hex(random_bytes(16));
       
    $confirmLink = $app->getBaseUrl() . "/acknowledge_scorecard.php?agent_id={$agentId}&eval_year={$year}&due_type=" . urlencode($dueType) . "&token={$token}";

    $finalScoreCardSum = $client_final_score * 0.4 + $supervisorScore * 0.2 + (($conductSummaryScore + $calculatedAttendanceSummary) / 2) * 0.4;

    // REPHRASED BODY TEMPLATE CONTENT CONTEXT: Removed action link shortcuts completely
    $mail->Body = "
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #334155; line-height: 1.6; margin: 0; padding: 0; background-color: #f8fafc; }
            .wrapper { max-width: 700px; margin: 40px auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
            .header { background-color: #0b0d17; padding: 32px; text-align: center; border-bottom: 4px solid #f4d068; }
            .header h2 { color: #ffffff; margin: 0; font-size: 18px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; }
            .content { padding: 40px; }
            .content p { margin: 0 0 16px 0; font-size: 14px; color: #475569; font-weight: 500; }
            .highlight { font-weight: 700; color: #0f172a; }
            .cycle-badge { background-color: #e07243; color: #ffffff; padding: 4px 12px; font-size: 11px; font-weight: 700; border-radius: 9999px; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 16px; }
            .score-table { width: 100%; border-collapse: collapse; margin: 24px 0; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; }
            .score-table th { background-color: #f0f2f5; color: #565d6d; font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 10px 14px; text-align: left; }
            .score-table td { padding: 12px 14px; font-size: 13px; border-bottom: 1px solid #e2e8f0; color: #424856; font-weight: 600; }
            .score-table .final-row { background-color: #e07243; color: #ffffff !important; font-weight: 800; }
            .score-table .final-row td { color: #ffffff !important; }
            .footer { background-color: #f8fafc; padding: 24px 40px; border-top: 1px dashed #e2e8f0; }
            .footer p { margin: 0; font-size: 11px; color: #94a3b8; line-height: 1.5; font-weight: 500; }
        </style>
    </head>
    <body>
        <div class='wrapper'>
            <div class='header'>
                <h2>Performance Evaluation Released</h2>
            </div>
            <div class='content'>
                <div class='cycle-badge'>" . htmlspecialchars($dueType ?? '') . "</div>
                <p>Dear <span class='highlight'>" . htmlspecialchars($agentName) . "</span>,</p>
                <p>Human Resources has finalized the consolidated scorecard data for your recent evaluation track window. Your multi-perspective performance metrics summary totals have been mapped cleanly below:</p>
                
                <table class='score-table'>
                    <thead>
                        <tr>
                            <th>Evaluation Channel Component</th>
                            <th style='text-align: center; width: 30%;'>Assigned Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Client Assessment Rating (40%)</td>
                            <td style='text-align: center; color: #424856;'>" . ($client_final_score > 0 ? number_format($client_final_score, 2) : '---') . "</td>
                        </tr>
                        <tr>
                            <td>Supervisor Review Rating (20%)</td>
                            <td style='text-align: center; color: #424856;'>" . ($supervisorScore > 0 ? number_format($supervisorScore, 2) : '---') . "</td>
                        </tr>
                        <tr>
                            <td>Human Resource Assessment (40%)</td>
                            <td style='text-align: center; color: #424856;'>" . ($hrScore > 0 ? number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2) : '---') . "</td>
                        </tr>
                        <tr class='final-row'>
                            <td>🎉 Final Cumulative Weighted Rating</td>
                            <td style='text-align: center; font-size: 15px;'>" . ($finalScoreCardSum > 0 ? number_format($finalScoreCardSum, 2) : '---') . "</td>
                        </tr>
                    </tbody>
                </table>

                <p>Your official <strong>detailed scorecard statement report document</strong> has been successfully generated and attached directly to this email transmission.</p>
                <p>Please download and review the attached PDF file component to examine row-by-row diagnostic score counts, target metric parameters, and explicit reviewer remarks. [<a href='$confirmLink'>Confirm Receipt</a>]</p>
                <p>Best regards,<br><span class='highlight'>Human Resource Department</span></p>
            </div>
            <div class='footer' style='display: -webkit-box; display: -ms-flexbox; display: flex; -webkit-box-align: start; -ms-flex-align: start; align-items: flex-start; gap: 16px;'>
                <!-- Left-aligned logo placeholder asset constraint -->
                <div style='-ms-flex-negative: 0; flex-shrink: 0;'>
                    <img src='assets/images/espc_logo.png' alt='Eversun Software Phil. Corp.' style='width: 90px; height: 90px; object-fit: contain; display: block;' width='90' height='90' />
                </div>
                
                <!-- Text body component mapping layout -->
                <div style='-webkit-box-flex: 1; -ms-flex-positive: 1; flex-grow: 1; padding-top: 4px;'>
                    <p style='margin-top: 0; margin-bottom: 0;'>
                        <strong>Confidentiality Notice:</strong> The attached file contains secure employee records metrics. Please protect your personal data files safely.
                    </p>
                </div>
            </div>
        </div>
    </body>
    </html>";
    
    $mail->AltBody = "Hello {$agentName}. Your evaluation for the {$dueType} cycle has been finalized with a score of " . ($finalScoreCardSum > 0 ? number_format($finalScoreCardSum, 2) : '---') . ". Please download the attached landscape PDF file to view your detailed scorecard.";

    // Set the recipient target correctly before executing send operations
    $mail->addAddress($agentEmail, $agentName);
    $mail->send();

    // Clear output buffer trace memory right before sending clean JSON responses
    if (ob_get_length()) ob_clean(); 
    echo json_encode([
        'success' => true,
        'message' => 'The scorecard PDF was generated via Dompdf in Legal Landscape format and attached cleanly to the email notification.'
    ]);


    // 5. INSERT HR NOTIFICATION RECORD INTO DATABASE TABLE
    // $notifTitle   = "Scorecard Dispatched to Agent";
    // $notifMessage = "HR dispatched {$dueType} ({$year}) scorecard email with confirmation link to {$agentName} ({$agentEmail}).";
    // $notifType    = "scorecard_dispatched";
    // $targetRole   = "HR";

    // $notifStmt = $conn->prepare("
    //     INSERT INTO notifications (
    //         user_id, 
    //         target_role, 
    //         title, 
    //         message, 
    //         notification_type, 
    //         reference_cycle, 
    //         eval_year, 
    //         is_read, 
    //         created_at
    //     ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, NOW())
    // ");

    // if ($notifStmt) {
    //     $notifStmt->bind_param("isssssi", $agentId, $targetRole, $notifTitle, $notifMessage, $notifType, $dueType, $year);
    //     $notifStmt->execute();
    // }

    exit;

} catch (\Exception $mailErr) {
    // Clear buffer memory leaks to prevent raw text tracking from throwing AJAX errors
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => false, 
        'message' => 'The landscape scorecard PDF compiled, but the mailing pipeline failed: ' . $mailErr->getMessage()
    ]);
    exit;
}