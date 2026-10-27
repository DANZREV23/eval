<?php
/**
 * api/send_agent_scorecard_email.php - Asynchronous Dompdf Landscape & PHPMailer Pipeline
 */

// 1. Force error visibility for diagnostic tracking
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
ini_set('memory_limit', '512M');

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

// Detect execution context parameter paths
$isDownloadStreamRequest = (isset($_GET['download_stream']) && $_GET['download_stream'] === '1');
$isPostSubmission = ($_SERVER['REQUEST_METHOD'] === 'POST');

// 2. Access Guard Check: Ensure only logged-in HR users can access this execution pipeline
if (!isset($_SESSION['auth_user']) || ($_SESSION['auth_user']['role'] !== 'HR' && $_SESSION['auth_user']['role'] !== 'Supervisor')) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized Access. Administrative validation failed.']);
    exit;
}

// 3. Request Method Verification (Bypass safely to allow GET for live previews and direct manual downloads)
if (!$isPostSubmission && !$isDownloadStreamRequest && !isset($_GET['agent_id'])) {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed. Expected a secure request matrix context.']);
    exit;
}

// Only enforce pure JSON headers if we are processing the asynchronous background AJAX POST from the modal button click
if ($isPostSubmission) {
    header('Content-Type: application/json');
}

// Extract parameters accurately from both POST data slots and GET URL parameters maps seamlessly
$agentId = $isPostSubmission ? ($_POST['agent_id'] ?? null) : ($_GET['agent_id'] ?? null);
$year    = $isPostSubmission ? ($_POST['eval_year'] ?? date('Y')) : ($_GET['eval_year'] ?? date('Y'));
$dueType = $isPostSubmission ? ($_POST['due_type'] ?? null) : ($_GET['due_type'] ?? null);

if (!$agentId || !$app->canViewAgent($conn, $agentId)) {
    if ($isPostSubmission) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized access or invalid agent specification.']);
        exit;
    }
    die("Unauthorized access or invalid agent specification.");
}

// Helper function to safely isolate floats
function parseFloat($val)
{
    return is_numeric($val) ? (float)$val : 0;
}

// Fetch dynamic evaluation layout parameters records
$performance = $app->getWeightedPerformance($conn, $agentId, $year, $dueType);
$result = $app->getPerformanceSummary($conn, $agentId, $year, $dueType);
$agentInfo = $app->getUserById($conn, $agentId, $dueType);

$clientScore     = parseFloat($performance['breakdown']['Client'] ?? 0);
$supervisorScore = parseFloat($performance['breakdown']['Supervisor'] ?? 0);
$hrScore         = parseFloat($performance['breakdown']['HR'] ?? 0);
$totalWeighted   = parseFloat($performance['total'] ?? 0);

$clientFinalScore     = 0;

$agentName  = $agentInfo ? $agentInfo['name'] : 'Employee';
$agentEmail = $agentInfo ? $agentInfo['email'] : null;

if (!$agentEmail && $isPostSubmission) {
    echo json_encode(['success' => false, 'message' => 'The system could not detect a valid email address bound to this employee profile.']);
    exit;
}

// Unpack recordsets into readable associative mapping arrays
$groupedData = [];
$hrEntries = [];
$comments = $performance['comments'] ?? [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if ($row['evaluator_role'] === 'HR') {
            $hrEntries[] = $row;
        }
        $groupedData[$row['evaluator_name']][] = $row;
    }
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
        .download-action-fab {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 99999;
            background-color: #fbbf24;
            color: #0f172a;
            padding: 12px 24px;
            border-radius: 9999px;
            font-weight: 900;
            text-transform: uppercase;
            font-size: 11px;
            border: 1px solid #f59e0b;
            cursor: pointer;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3);
            text-decoration: none;
            display: inline-block;
        }
        
        /* Apply 85% zoom optimizations only inside the Dompdf engine context */
        @media print {
            body {
                zoom: 0.85;
                transform: scale(0.85);
                transform-origin: top left;
                width: 117.6%;
            }
            .discrete-print-hidden {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                width: 0 !important;
                opacity: 0 !important;
            }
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
                <td style="text-align: left; font-weight: bold; text-transform: uppercase;">Confidential Performance Evaluation Sheet</td>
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
    foreach ($groupedData as $evaluatorName => $entries):
        $evaluatorRole = $entries[0]['evaluator_role'];
        if ($evaluatorRole === 'HR') continue;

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
        $roles = array_map('trim', explode(',', $evaluatorRole));

        $roleRatingValue = in_array('Client', $roles, true)
            ? $clientScore
            : $supervisorScore;
        // $roleRatingValue = ($evaluatorRole === 'Client') ? $clientScore : $supervisorScore;

        $clientFinalScore = $entries[0]['client_final_score'] ?? 0; // Default to 0 if not set
    ?>
        <div class="sheet-wrapper">
            <?php
                $roles = array_map('trim', explode(',', $evaluatorRole ?? ''));

                $displayRole = in_array('Client', $roles, true)
                    ? 'Client'
                    : (in_array('Supervisor', $roles, true) ? 'Supervisor' : $evaluatorRole);
                ?>
            <div class="sheet-header-banner"><?= $displayRole === 'Supervisor' ? 'AGENT ' : '' ?><?= strtoupper($displayRole) ?>'S REVIEW</div>
            <div style="padding: 12px;">
                <table class="profile-table">
                    <tr>
                        <td width="15%">Name:</td>
                        <td width="35%" class="val"><?= htmlspecialchars($agentInfo['name']) ?></td>
                        <td width="15%">Client:</td>
                        <td width="35%" class="val">
                            <?php
                                $clientNames[] = ($entries[0]['evaluator_name'] != $agentInfo['supervisor_name']) ? $entries[0]['evaluator_name'] : null;

                                $clientNamesCom = implode(', ', array_unique(array_filter(array_map(fn($n) => trim((string)$n, " \t\n\r\0\x0B,"), $clientNames))));
                            ?>
                            <?= $displayRole === 'Supervisor' ? $clientNamesCom : htmlspecialchars($entries[0]['evaluator_name']); ?>
                            
                        </td>
                    </tr>
                    <tr>
                        <td>Position:</td>
                        <td class="val"><?= htmlspecialchars($agentInfo['position'] ?? '---') ?></td>
                        <td>Period:</td>
                        <td class="val">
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

                <?php if (in_array('Client', array_map('trim', explode(',', $entries[0]['evaluator_role'] ?? '')), true)): ?>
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
                                            <tr class="<?= $row['is_na'] ? 'bg-na-row' : '' ?>" style="">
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
                                            <strong><?= $entries[0]['calculated_total_score'] > 0 ? number_format($entries[0]['calculated_total_score'], 2) : '---' ?></strong>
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
                        <?= isset($entries[0]['comments']) ? '"' . htmlspecialchars($entries[0]['comments']) . '"' : 'No formal summary remarks logged.' ?>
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
                                foreach ($hrConductRows as $row): 
                                ?>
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
                            <div style="border-bottom: 1px solid #fde68a;">CLIENT REVIEW RATING (40%): <span style="float: right; font-weight: 900;"><?= $clientFinalScore > 0 ? number_format($clientFinalScore, 2) : '---' ?></span></div>
                            <div style="border-bottom: 1px solid #fde68a;">AGENT SUPERVISOR REVIEW RATING (20%): <span style="float: right; font-weight: 900;"><?= $supervisorScore > 0 ? number_format($supervisorScore, 2) : '---' ?></span></div>
                            <div style="border-bottom: 1px solid #fde68a;">HR REVIEW RATING (40%): <span style="float: right; font-weight: 900;"><?= ($calculatedAttendanceSummary > 0 && $conductSummaryScore > 0)  ? number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2) : '---' ?></span></div>
                        </td>
                        <td width="5%">&nbsp;</td>
                        <td width="25%">
                            <div class="final-badge">
                                <div style="font-size: 8px; font-weight: bold; color: #78350f; letter-spacing: 0.5px; margin-bottom: 2px;">FINAL GRADE</div>
                                <?php
                                    // $hrTotalWeighted = number_format(($conductSummaryScore + $calculatedAttendanceSummary) / 2, 2);
                                    // $finalWeighted = $totalWeighted + $hrTotalWeighted * 0.4; // Assuming HR contributes 40% to the final grade

                                    $finalScoreCard = 0;

                                    $clientScore = $clientFinalScore > 0 ? number_format($clientFinalScore * 0.4, 2) : 0; // 40% weight
                                    $supervisorScoreWeighted = $supervisorScore > 0 ? number_format($supervisorScore * 0.2, 2) : 0; // 20% weight
                                    $hrScore = ($calculatedAttendanceSummary > 0 && $conductSummaryScore > 0) ? number_format((($conductSummaryScore + $calculatedAttendanceSummary) / 2) * 0.4, 2) : 0; // 40% weight
                                    $finalScoreCard = $clientScore + $supervisorScoreWeighted + $hrScore;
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

    <!-- Hides interactive button element context natively when building file binaries payload -->
    <?php if (!$isDownloadStreamRequest): ?>
        <a id="downloadPdfFab" href="?<?= http_build_query(array_merge($_GET, ['download_stream' => '1'])) ?>" class="download-action-fab discrete-print-hidden">
            Download Evaluation Report
        </a>
    <?php endif; ?>
</body>
</html>
<?php
$html = ob_get_clean();

// -------------------------------------------------------------
// DIRECT DOWNLOAD ROUTE: Intercepts and streams binary down if target parameter switch matching is found
// -------------------------------------------------------------
if ($isDownloadStreamRequest) {
    if (ob_get_length()) ob_clean();

    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false); 

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('Legal', 'landscape');
    $dompdf->render();

    $cleanFilename = "Evaluation_Report_" . str_replace(' ', '_', $agentName) . "_{$year}.pdf";
    $dompdf->stream($cleanFilename, ["Attachment" => true]);
    exit;
}

// -------------------------------------------------------------
// BACKWARD EMAIL SYNC PIEPLINE: Process compilation rules only if AJAX POST payload hits route
// -------------------------------------------------------------
if ($isPostSubmission) {
    try {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false); 

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('Legal', 'landscape');
        $dompdf->render();

        $pdfBinaryPayload = $dompdf->output();
    } catch (\Exception $pdfErr) {
        echo json_encode(['success' => false, 'message' => 'Dompdf background processing failure: ' . $pdfErr->getMessage()]);
        exit;
    }
}

// -------------------------------------------------------------
// STANDARD VIEW PREVIEW FALLBACK OVERRIDE: Shows full HTML layout in browser cleanly first
// -------------------------------------------------------------
echo $html;
?>