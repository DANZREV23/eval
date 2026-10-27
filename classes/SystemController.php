<?php
// Manually include the files (No Composer Autoloader required!)

error_reporting(0);


class SystemController
{
    public $user;
    public $activeTab;
    public $hasEntryPower;
    public $hasAdminPower;
    public $showWelcome;

    public function __construct($dbConn)
    {
        $this->initSession();

        // 1. Define pages that DO NOT require a logged-in session
        $currentPage = basename($_SERVER['PHP_SELF']);
        $publicPages = ['login.php', 'reset_password.php', 'client_evaluation.php', 'client_evaluation_submit.php'];

        // 2. Only check authentication if the current page isn't in the public list
        if (!in_array($currentPage, $publicPages)) {
            $this->checkAuth();
        }

        $this->setupPermissions();
    }

    private function initSession()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // 1-Hour Expiry Logic
        $timeout = 14400;
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout) {
            $this->logout();
        }
        $_SESSION['last_activity'] = time();
    }

    private function checkAuth()
    {
        if (!isset($_SESSION['auth_user'])) {
            header("Location: " . $this->getBaseUrl() . "/login.php");
            exit;
        }
        $this->user = $_SESSION['auth_user'];
    }

    /**
     * Authenticate user and initialize session
     * @return string|bool Returns true on success, error message on failure
     */
    public function login($conn, $email, $password)
    {
        // 1. Only search by email. We need to fetch the 'password' hash from the DB.
        $stmt = $conn->prepare("SELECT id, name, first_name, middle_name, last_name, email, role, password FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        // 2. Check if the user exists
        if ($user = $result->fetch_assoc()) {

            // 3. Verify the plain text $password against the $user['password'] hash
            if (password_verify($password, $user['password'])) {

                // Success! Remove the hash from the array before saving to session for security
                unset($user['password']);

                $_SESSION['auth_user'] = $user;
                $_SESSION['last_activity'] = time();
                return true;
            }
        }

        // 4. Return a generic error message (Security best practice)
        return "Invalid credentials or account does not exist.";
    }

    /**
     * Check if a user is currently logged in
     */
    public function isLoggedIn()
    {
        return isset($_SESSION['auth_user']);
    }

    private function setupPermissions()
    {
        $this->activeTab = $_GET['tab'] ?? 'evaluation';

        // 2. STANDARD AUTHENTICATED SYSTEM FLOW
        // This executes normally for your logged-in Admin, HR, Supervisor, and Agents
        $role = $this->user['role'] ?? 'Guest';
        $this->hasEntryPower = in_array($role, ["Admin", "HR", "Supervisor", "Client"]);
        $this->hasAdminPower = in_array($role, ["Admin", "Supervisor"]);

        // Secure Admin Tabs
        if (!$this->hasAdminPower && in_array($this->activeTab, ['questions', 'users', 'assign_management'])) {
            $this->activeTab = 'evaluation';
        }

        $this->showWelcome = in_array($this->activeTab, ['evaluation', 'evaluate']);
    }

    public function getFirstName()
    {
        return explode(' ', htmlspecialchars($this->user['name']))[0];
    }

    public function logout()
    {
        session_unset();
        session_destroy();
        header("Location: " . $this->getBaseUrl() . "/login.php");
        exit;
    }

    /**
     * Returns the normalized whitelisted cycle name for a manual override,
     * or null when the override is empty/not recognized (fall back to auto logic).
     */
    private function resolveManualMilestone($conn, $manualCycle)
    {
        if ($manualCycle === null || trim((string)$manualCycle) === '') {
            return null;
        }
        $normalized = str_replace('-', ' ', trim((string)$manualCycle));
        $validCycles = [
            '3rd Month Probationary',
            '5th Month Regularization',
            'Annual Review',
            'Mid-Year Review',
        ];
        foreach ($validCycles as $valid) {
            if (strcasecmp($valid, $normalized) === 0) {
                return $valid;
            }
        }
        return null;
    }

    public function getPendingAgents($conn, $agentId = null, $manualCycle = null)
    {
        $currentYear = date('Y');
        $evaluatorId = $this->user['id'];
        $role = $this->user['role'];

        // Manual override must match a whitelisted cycle name, otherwise use auto logic
        $manualMatch = $this->resolveManualMilestone($conn, $manualCycle);
        if ($manualMatch !== null) {
            $milestoneCondition = "'" . $conn->real_escape_string($manualMatch) . "'";
            $dateGuardClause = "";
        } else {
            $milestoneCondition = "CASE
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                    THEN '3rd Month Probationary'
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                    THEN '5th Month Regularization'
                ELSE
                    CASE
                        WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2
                        OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                            THEN 'Annual Review'
                        ELSE 'Mid-Year Review'
                    END
            END";

            $dateGuardClause = "AND CURRENT_DATE() >= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)";
        }

        // Dynamic expressions to compute the exact due month
        $dueMonthCondition = "CASE
            WHEN ($milestoneCondition) = '3rd Month Probationary'
                THEN MONTH(DATE_ADD(u.date_hired, INTERVAL 3 MONTH))
            WHEN ($milestoneCondition) = '5th Month Regularization'
                THEN MONTH(DATE_ADD(u.date_hired, INTERVAL 5 MONTH))
            WHEN ($milestoneCondition) = 'Mid-Year Review'
                THEN MONTH(DATE_ADD(u.date_hired, INTERVAL 6 MONTH))
            ELSE MONTH(u.date_hired)
        END";

        $dueMonthNameCondition = "MONTHNAME(
            CASE
                WHEN ($milestoneCondition) = '3rd Month Probationary'
                    THEN DATE_ADD(u.date_hired, INTERVAL 3 MONTH)
                WHEN ($milestoneCondition) = '5th Month Regularization'
                    THEN DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                WHEN ($milestoneCondition) = 'Mid-Year Review'
                    THEN DATE_ADD(u.date_hired, INTERVAL 6 MONTH)
                ELSE u.date_hired
            END
        )";

        if ($role === 'Client') {
            $query = "SELECT u.id, u.name, u.position, u.date_hired,
                            ($milestoneCondition) AS current_due_type,
                            ($dueMonthCondition) AS due_month,
                            ($dueMonthNameCondition) AS due_month_name
                    FROM users u
                    JOIN client_agent_mapping cam ON u.id = cam.agent_id
                    LEFT JOIN evaluations e ON u.id = e.agent_id
                        AND e.evaluator_id = ?
                        AND e.evaluation_year = ?
                        AND LOWER(REPLACE(e.evaluation_type, '-', ' ')) = LOWER(REPLACE(($milestoneCondition), '-', ' '))
                    WHERE cam.client_id = ?
                        AND u.role = 'Agent'
                        $dateGuardClause
                        AND e.id IS NULL" . ($agentId ? " AND u.id = ?" : "");

            $stmt = $conn->prepare($query);
            if ($agentId) {
                $stmt->bind_param("iiii", $evaluatorId, $currentYear, $evaluatorId, $agentId);
            } else {
                $stmt->bind_param("iii", $evaluatorId, $currentYear, $evaluatorId);
            }
        } else {
            $query = "SELECT u.id, u.employee_id, u.name, u.position, u.date_hired,
                        CONCAT_WS(', ', NULLIF(TRIM(u.last_name), ', '), NULLIF(TRIM(u.first_name), '')) as agent_name,
                        ($milestoneCondition) AS current_due_type,
                        ($dueMonthCondition) AS due_month,
                        ($dueMonthNameCondition) AS due_month_name,
                        (
                            SELECT COUNT(*)
                            FROM evaluations e
                            JOIN users ev ON e.evaluator_id = ev.id
                            WHERE e.agent_id = u.id
                            AND ev.role = ?
                            AND e.evaluation_year = ?
                            AND LOWER(REPLACE(e.evaluation_type, '-', ' ')) = LOWER(REPLACE(($milestoneCondition), '-', ' '))
                        ) AS is_already_evaluated

                    FROM users u
                    WHERE FIND_IN_SET('Agent', REPLACE(u.role, ', ', ',')) AND u.status != 'deleted'
                        $dateGuardClause"
                        . ($agentId ? " AND u.id = ?" : "") . " ORDER BY agent_name ASC";

            $stmt = $conn->prepare($query);

            if ($agentId) {
                $stmt->bind_param("sii", $role, $currentYear, $agentId);
            } else {
                $stmt->bind_param("si", $role, $currentYear);
            }
        }

        $stmt->execute();
        return $stmt->get_result();
    }

    public function getRoleQuestions($conn, $selectedAgentId = null, $manualCycle = null)
    {
        $role = $this->user['role'];
        $userId = $this->user['id'];


        // Manual override must match a whitelisted cycle name, otherwise use auto logic
        $manualMatch = $this->resolveManualMilestone($conn, $manualCycle);
        if ($manualMatch !== null) {
            $milestoneCondition = "'" . $conn->real_escape_string($manualMatch) . "'";
            $currentYear = date('Y'); // Adjusted to check the previous year for manual cycles
        } else {
            $currentYear = date('Y');
            $milestoneCondition = "CASE
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                    THEN '3rd Month Probationary'
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                    THEN '5th Month Regularization'
                ELSE
                    CASE
                        WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2
                          OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                            THEN 'Annual Review'
                        ELSE 'Mid-Year Review'
                    END
                END";
        }

        if ($role === 'Client') {
            /**
             * LOGIC:
             * 1. Get questions where target_role is 'Client' or 'All'
             * 2. OR questions linked in 'question_assignments' for this specific Client-Agent pair
             */
            $query = "SELECT DISTINCT q.* FROM questions q
                  LEFT JOIN question_assignments qa ON q.id = qa.question_id
                  LEFT JOIN client_agent_mapping cam ON qa.mapping_id = cam.id
                  WHERE (q.target_role = 'Client' OR q.target_role = 'All')
                     OR (cam.client_id = ? AND cam.agent_id = ?)";

            $stmt = $conn->prepare($query);
            $stmt->bind_param("ii", $userId, $selectedAgentId);
        } else {
            /**
             * HR / Supervisor / Agent (Self) logic:
             * Standard role-based fetch with a subquery exception check.
             * Excludes all rows if this evaluator role already created a completed record for this milestone cycle.
             */
            $query = "SELECT q.* FROM questions q
                  WHERE (q.target_role = ? OR q.target_role = 'All')
                    -- CRITICAL SECURITY FILTER: Hides questions if an evaluation was already recorded for this period
                    AND NOT EXISTS (
                        SELECT 1
                        FROM evaluations e
                        JOIN users ev ON e.evaluator_id = ev.id
                        JOIN users u ON e.agent_id = u.id
                        WHERE e.agent_id = ?
                          AND ev.role = ?
                          AND e.evaluation_year = ?
                          AND LOWER(REPLACE(e.evaluation_type, '-', ' ')) = LOWER(REPLACE(($milestoneCondition), '-', ' '))
                    )
                  ORDER BY q.category ASC, q.id ASC";

            $stmt = $conn->prepare($query);
            // Bind parameters safely: role string, agent ID, evaluator role, and current cycle year
            $stmt->bind_param("sisi", $role, $selectedAgentId, $role, $currentYear);
        }

        $stmt->execute();
        return $stmt->get_result();
    }

    public function getClientQuestions($conn, $selectedAgentId, $clientId)
    {
        $currentYear = date('Y');
        /**
         * LOGIC:
         * 1. Get questions where target_role is 'Client' or 'All'
         * 2. OR questions linked in 'question_assignments' for this specific Client-Agent pair
         */
        $query = "SELECT DISTINCT q.* FROM questions q
                LEFT JOIN question_assignments qa ON q.id = qa.question_id
                LEFT JOIN client_agent_mapping cam ON qa.mapping_id = cam.id
                WHERE (q.target_role = 'Client' OR q.target_role = 'All')
                OR (cam.client_id = ? AND cam.agent_id = ?)";

        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $clientId, $selectedAgentId);
        $stmt->execute();
        return $stmt->get_result();
    }

    /**
     * Get a list of agents the current user is allowed to view
     */
    public function getAvailableAgents($conn)
    {
        $role = $this->user['role'];
        $userId = $this->user['id'];

        if (in_array($role, ['Admin', 'HR', 'Supervisor'])) {
            $query = "SELECT id, name, position, date_hired FROM users WHERE role = 'Agent' ORDER BY name";
            return $conn->query($query);
        } elseif ($role === 'Client') {
            $query = "SELECT
                u.id,
                u.name,
                u.email,
                u.position,
                u.date_hired,
                CASE
                --     THEN '3rd Month Probationary'
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                    THEN '3rd Month Probationary'

                -- 2. Greater than 3 Months up to exactly 5 Months from hire date
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                    THEN '5th Month Regularization'

                -- 3. RECURRING CYCLE FOR REGULAR EMPLOYEES
                ELSE
                    CASE
                        -- ANNUAL REVIEW: If they just hit their anniversary (Month 0 to 2)
                        -- OR if they are greater than 6 months past it (Month 7 to 11) approaching the next one.
                        WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2
                        OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                            THEN 'Annual Review'

                        -- MID-YEAR REVIEW: Months 3, 4, 5, and 6 fall cleanly into the Mid-Year block
                        ELSE 'Mid-Year Review'
                    END
                END AS current_due_type,
                -- Step 1: Check which pillars have submitted for the specific year
                MAX(CASE WHEN eval_user.role = 'HR' THEN 1 ELSE 0 END) as has_hr,
                MAX(CASE WHEN eval_user.role = 'Supervisor' THEN 1 ELSE 0 END) as has_sup,
                MAX(CASE WHEN eval_user.role = 'Client' THEN 1 ELSE 0 END) as has_client,
                -- Step 2: Multi-Level Status Logic
                CASE
                    WHEN COUNT(DISTINCT CASE WHEN eval_user.role IN ('HR', 'Client', 'Supervisor') THEN eval_user.role END) = 3
                        THEN 'Completed'
                    WHEN COUNT(DISTINCT CASE WHEN eval_user.role IN ('HR', 'Client', 'Supervisor') THEN eval_user.role END) > 0
                        THEN 'In Progress'
                    ELSE 'Review Required'
                END AS eval_status
            FROM users u
            -- Filter list to ONLY show agents mapped to this specific Client
            INNER JOIN client_agent_mapping cam ON u.id = cam.agent_id
            -- Join evaluations for the current cycle
            LEFT JOIN evaluations e ON u.id = e.agent_id
            LEFT JOIN users eval_user ON e.evaluator_id = eval_user.id
            WHERE u.role = 'Agent'
            -- CRITICAL FILTER: Excludes newly hired agents who haven't reached their 3rd-month evaluation window yet
  			AND CURRENT_DATE() >= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
            AND cam.client_id = ?
            GROUP BY u.id
            ORDER BY u.name ASC";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            return $stmt->get_result();
        }
        return null; // Agents cannot see other agents
    }

    //get all supervisors role
    public function getAllSeupervisor($conn, $role)
    {
        $query = "SELECT id, name, first_name, middle_name, last_name FROM users WHERE role = '" . $role . "' ORDER BY name";
        return $conn->query($query);
    }

    /**
     * Fetches a single user's record by their ID
     */
    public function getUserById($conn, $id, $dueType = null)
    {
        // 1. Dynamic query injection based on whether a specific type constraint is passed
        $evaluationFilter = "";
        if (!empty($dueType)) {
            $evaluationFilter = " AND e.evaluation_type = ? ";
        }

        $sql = "SELECT
            u.id AS id,
            u.name AS name,
            u.email AS email,
            u.role AS role,
            u.position AS position,
            u.date_hired AS date_hired,
            u.created_at AS created_at,
            cam.client_id,
            client.name AS client_name,
            client.email AS client_email,

            /* EXTRACTED EVALUATOR NAMES BASED ON MATCHING REVIEWS */
            (SELECT hr_user.name
            FROM evaluations ev
            JOIN users hr_user ON ev.evaluator_id = hr_user.id
            WHERE ev.agent_id = u.id
            AND ev.evaluation_year = e.evaluation_year
            AND ev.evaluation_type = e.evaluation_type
            AND hr_user.role = 'HR'
            LIMIT 1) AS hr_name,

            (SELECT sup_user.name
            FROM evaluations ev
            JOIN users sup_user ON ev.evaluator_id = sup_user.id
            WHERE ev.agent_id = u.id
            AND ev.evaluation_year = e.evaluation_year
            AND ev.evaluation_type = e.evaluation_type
            AND sup_user.role = 'Supervisor'
            LIMIT 1) AS supervisor_name,

            e.evaluation_type AS evaluation_type,
            e.evaluation_year AS evaluation_year,

            /* PERIOD START DATE ENGINE (Normalized to whole months) */
            /* 2. FIXED: START DATE (Anchors back to the hire month relative to the active evaluation year) */
            (CASE
                WHEN e.evaluation_type = '3rd Month Probationary'
                    THEN STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d')

                WHEN e.evaluation_type = '5th Month Regularization'
                    THEN STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d')

                -- Mid-Year and Annual Reviews look back exactly 1 year from the evaluation year anchor
                ELSE STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d')
            END) AS period_start_date,

            /* 3. FIXED: END DATE (Calculates the clean relative month caps matching the cycle) */
            (CASE
                WHEN e.evaluation_type = '3rd Month Probationary'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 2 MONTH))

                WHEN e.evaluation_type = '5th Month Regularization'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 4 MONTH))

                -- Mid-Year Review spans exactly 6 months (INTERVAL 5 MONTH from start)
                WHEN e.evaluation_type = 'Mid-Year Review' OR e.evaluation_type LIKE '%6 Month%'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d'), INTERVAL 5 MONTH))

                -- Annual Review spans exactly 12 months (INTERVAL 11 MONTH from start)
                WHEN e.evaluation_type = 'Annual Review'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d'), INTERVAL 11 MONTH))

                ELSE LAST_DAY(DATE_ADD(STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d'), INTERVAL 11 MONTH))
            END) AS period_end_date,

            /* PERIOD END DATE ENGINE (Explicitly distinguishes tracking intervals) */
            (CASE
                WHEN e.evaluation_type = '3rd Month Probationary'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 2 MONTH))

                WHEN e.evaluation_type = '5th Month Regularization'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 4 MONTH))

                WHEN e.evaluation_type = 'Mid-Year Review' OR e.evaluation_type LIKE '%6 Month%'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d'), INTERVAL 5 MONTH))

                WHEN e.evaluation_type = 'Annual Review'
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d'), INTERVAL 11 MONTH))

                ELSE LAST_DAY(DATE_ADD(STR_TO_DATE(CONCAT(e.evaluation_year - 1, '-', MONTH(u.date_hired), '-01'), '%Y-%m-%d'), INTERVAL 11 MONTH))
            END) AS period_end_date

        FROM users u
        JOIN client_agent_mapping cam ON u.id = cam.agent_id
        JOIN users client ON cam.client_id = client.id

        /* FIXED: Locks evaluation parameters securely to force a separation between records */
        INNER JOIN evaluations e ON u.id = e.agent_id {$evaluationFilter}

        WHERE u.id = ? AND u.status != 'deleted'
        ORDER BY e.created_at DESC
        LIMIT 1";

        $stmt = $conn->prepare($sql);

        // 2. Bind the arguments dynamically depending on whether $dueType was provided
        if (!empty($dueType)) {
            $stmt->bind_param("si", $dueType, $id);
        } else {
            $stmt->bind_param("i", $id);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        $stmt->close();

        return $data;
    }

    /**
     * Verify if the current user has permission to view a specific agent's report
     */
    public function canViewAgent($conn, $agentId)
    {
        $role = $this->user['role'];
        $userId = $this->user['id'];

        if (in_array($role, ['Admin', 'HR', 'Supervisor'])) return true;
        if ($role === 'Agent' && $agentId == $userId) return true;
        if ($role === 'Client') {
            $stmt = $conn->prepare("SELECT id FROM client_agent_mapping WHERE client_id = ? AND agent_id = ?");
            $stmt->bind_param("ii", $userId, $agentId);
            $stmt->execute();
            return $stmt->get_result()->num_rows > 0;
        }
        return false;
    }

    /**
     * Fetch detailed performance data grouped by Evaluator
     */
    public function getPerformanceSummary($conn, $agentId, $year, $dueType)
{
    $query = "SELECT
        e.id AS evaluation_id,
        e.evaluator_id,
        e.comments,
        u.name AS evaluator_name,
        u.role AS evaluator_role,
        cam.weight_percentage,
        cam.assigned_hours,
        q.question_text,
        q.description AS question_desc,
        ers.score AS evaluation_rating_score,

        -- Isolate the category derivation to a sub-lookup to guarantee zero row duplicates
        IFNULL(
            (
                SELECT DISTINCT inner_qa.category
                FROM question_assignments inner_qa
                JOIN client_agent_mapping sub_cam
                    ON sub_cam.id = inner_qa.mapping_id
                WHERE inner_qa.question_id = q.id
                AND sub_cam.agent_id = e.agent_id
                LIMIT 1
            ),
            q.category
        ) AS category,

        er.score,
        er.comment AS feedback,
        e.created_at,

        /* 1. CALCULATES THE AVERAGE SCORE PER CATEGORY FOR THIS SPECIFIC EVALUATION */
        AVG(er.score) OVER(
            PARTITION BY
                e.id,
                IFNULL(
                    (
                        SELECT DISTINCT inner_qa.category
                        FROM question_assignments inner_qa
                        JOIN client_agent_mapping sub_cam
                            ON sub_cam.id = inner_qa.mapping_id
                        WHERE inner_qa.question_id = q.id
                        AND sub_cam.agent_id = e.agent_id
                        LIMIT 1
                    ),
                    q.category
                )
        ) AS category_average,

        /* ATTENDANCE WEIGHTED TOTAL SCORE ENGINE */
        SUM(
            CASE
                WHEN LOWER(q.question_text) LIKE '%tardiness%'
                    OR LOWER(q.question_text) LIKE '%late%'
                    THEN er.score * 0.30

                WHEN LOWER(q.question_text) LIKE '%absence%'
                    THEN er.score * 0.50

                WHEN LOWER(q.question_text) LIKE '%half day%'
                    OR LOWER(q.question_text) LIKE '%half-day%'
                    THEN er.score * 0.10

                WHEN LOWER(q.question_text) LIKE '%undertime%'
                    THEN er.score * 0.10

                ELSE 0
            END
        ) OVER(
            PARTITION BY
                e.id,
                CASE
                    WHEN LOWER(
                        IFNULL(
                            (
                                SELECT DISTINCT inner_qa.category
                                FROM question_assignments inner_qa
                                JOIN client_agent_mapping sub_cam
                                    ON sub_cam.id = inner_qa.mapping_id
                                WHERE inner_qa.question_id = q.id
                                AND sub_cam.agent_id = e.agent_id
                                LIMIT 1
                            ),
                            q.category
                        )
                    ) LIKE '%attendance%'
                    THEN 'Attendance'
                    ELSE NULL
                END
        ) AS attendance_total_weighted_score,

        /* 2. AUTOMATICALLY CALCULATES A UNIFORM SPLIT OVER TOTAL DISTINCT CATEGORIES */
        (
            SELECT AVG(sub_computed.cat_score)
            FROM (
                SELECT
                    inner_er.evaluation_id,
                    AVG(inner_er.score) AS cat_score
                FROM evaluation_results inner_er
                JOIN questions inner_q
                    ON inner_er.question_id = inner_q.id
                JOIN evaluations inner_e
                    ON inner_er.evaluation_id = inner_e.id
                GROUP BY
                    inner_er.evaluation_id,
                    IFNULL(
                        (
                            SELECT DISTINCT qa_sub.category
                            FROM question_assignments qa_sub
                            JOIN client_agent_mapping cam_sub
                                ON cam_sub.id = qa_sub.mapping_id
                            WHERE qa_sub.question_id = inner_q.id
                            AND cam_sub.agent_id = inner_e.agent_id
                            LIMIT 1
                        ),
                        inner_q.category
                    )
            ) sub_computed
            WHERE sub_computed.evaluation_id = e.id
        ) AS calculated_total_score,

        /* 3. CALCULATES COMBINED CLIENT FINAL SCORE
           ACROSS ALL CLIENT EVALUATORS FOR THIS AGENT */
        (
            SELECT SUM(
                c_score.total_score *
                CASE
                    WHEN c_cam.weight_percentage > 1
                        THEN (c_cam.weight_percentage / 100.0)
                    ELSE IFNULL(c_cam.weight_percentage, 0)
                END
            )
            FROM evaluations c_e

            JOIN users c_u
                ON c_e.evaluator_id = c_u.id

            /*
             * FIXED FOR COMMA-SEPARATED ROLES.
             *
             * Supports:
             * Client
             * Client,Supervisor
             * HR,Client
             * HR, Client, Supervisor
             */
            AND FIND_IN_SET(
                'Client',
                REPLACE(c_u.role, ', ', ',')
            ) > 0

            LEFT JOIN client_agent_mapping c_cam
                ON c_cam.client_id = c_e.evaluator_id
                AND c_cam.agent_id = c_e.agent_id

            JOIN (
                SELECT
                    sub_er.evaluation_id,
                    AVG(sub_er.cat_score) AS total_score
                FROM (
                    SELECT
                        er_sub.evaluation_id,
                        AVG(er_sub.score) AS cat_score
                    FROM evaluation_results er_sub
                    JOIN questions q_sub
                        ON er_sub.question_id = q_sub.id
                    JOIN evaluations e_sub
                        ON er_sub.evaluation_id = e_sub.id
                    GROUP BY
                        er_sub.evaluation_id,
                        IFNULL(
                            (
                                SELECT DISTINCT qa_sub.category
                                FROM question_assignments qa_sub
                                JOIN client_agent_mapping cam_sub
                                    ON cam_sub.id = qa_sub.mapping_id
                                WHERE qa_sub.question_id = q_sub.id
                                AND cam_sub.agent_id = e_sub.agent_id
                                LIMIT 1
                            ),
                            q_sub.category
                        )
                ) sub_er
                GROUP BY sub_er.evaluation_id
            ) c_score
                ON c_score.evaluation_id = c_e.id

            WHERE c_e.agent_id = e.agent_id
            AND c_e.evaluation_year = e.evaluation_year
            AND c_e.evaluation_type = e.evaluation_type
            AND c_e.status != 'deleted'

        ) AS client_final_score

    FROM evaluation_results er

    JOIN questions q
        ON er.question_id = q.id

    JOIN evaluations e
        ON er.evaluation_id = e.id

    JOIN evaluation_rating ers
        ON ers.evaluation_id = e.id

    JOIN users u
        ON e.evaluator_id = u.id

    LEFT JOIN client_agent_mapping cam
        ON cam.client_id = e.evaluator_id
        AND cam.agent_id = e.agent_id

    WHERE e.agent_id = ?
    AND e.evaluation_year = ?
    AND e.status != 'deleted'
    AND e.evaluation_type = ?

    ORDER BY

        /*
         * FIXED FOR COMMA-SEPARATED ROLES.
         *
         * Priority:
         * Client = 1
         * Supervisor = 2
         * HR = 3
         * Everything else = 4
         *
         * FIND_IN_SET() works even when a user has multiple roles.
         */
        CASE
            WHEN FIND_IN_SET(
                'Client',
                REPLACE(u.role, ', ', ',')
            ) > 0
                THEN 1

            WHEN FIND_IN_SET(
                'Supervisor',
                REPLACE(u.role, ', ', ',')
            ) > 0
                THEN 2

            WHEN FIND_IN_SET(
                'HR',
                REPLACE(u.role, ', ', ',')
            ) > 0
                THEN 3

            ELSE 4
        END ASC,

        u.name DESC,
        e.created_at DESC,
        q.id ASC";

    $stmt = $conn->prepare($query);

    if (!$stmt) {
        throw new Exception(
            "Failed to prepare getPerformanceSummary query: " . $conn->error
        );
    }

    $stmt->bind_param(
        "iis",
        $agentId,
        $year,
        $dueType
    );

    if (!$stmt->execute()) {
        throw new Exception(
            "Failed to execute getPerformanceSummary query: " . $stmt->error
        );
    }

    return $stmt->get_result();
}

    /**
     * Get all evaluation questions ordered by newest first
     */
    public function getAllQuestions($conn, $qmanager = false)
    {
        if ($qmanager) {
            return $conn->query("SELECT * FROM questions ORDER BY id DESC");
        }
        return $conn->query("SELECT q.* FROM questions q
            WHERE q.target_role = 'Custom Task'
            AND NOT EXISTS (
                SELECT 1
                FROM question_assignments qa
                WHERE qa.question_id = q.id
            )
            ORDER BY q.id DESC;");
    }

    /**
     * Logic to add a new evaluation question
     */
    public function addQuestion($conn, $text, $role, $description)
    {
        if ($role === 'Custom Task') {
            $category = 'Task'; 
        } else {
            $category = 'General'; 
        }

        $stmt = $conn->prepare("INSERT INTO questions (question_text, description, target_role, category) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $text, $description, $role, $category);

        if ($stmt->execute()) {
            $lastId = $stmt->insert_id ?: $conn->insert_id;
            $stmt->close();
            return $lastId; // Returns integer ID on success
        }

        $stmt->close();
        return false; // Returns false on failure
    }

    /**
     * Update an existing question and its description
     */
    public function updateQuestion($conn, $id, $text, $role, $description)
    {
        if ($role === 'Custom Task') {
            $category = 'Task'; // Peer evaluations should be visible to everyone, so we store them as 'All' in the DB
        } else {
            $category = 'General'; // Default category logic
        }
        $stmt = $conn->prepare("UPDATE questions SET question_text = ?, target_role = ?, description = ?, category = ? WHERE id = ?");
        $stmt->bind_param("ssssi", $text, $role, $description, $category, $id);
        return $stmt->execute();
    }

    /**
     * Fetch a single question for editing
     */
    public function getQuestionById($conn, $id)
    {
        $stmt = $conn->prepare("SELECT * FROM questions WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    /**
     * Logic to remove a question and associated historical data
     */
    public function deleteQuestion($conn, $id)
    {
        // Start Transaction to ensure data integrity
        $conn->begin_transaction();

        try {
            // 1. Delete scores associated with this question
            $stmt1 = $conn->prepare("DELETE FROM evaluation_results WHERE question_id = ?");
            $stmt1->bind_param("i", $id);
            $stmt1->execute();

            // 2. Cleanup evaluations that have no more results (preventing ghost evaluations)
            // This looks for evaluations where the results were just wiped out
            $cleanupSql = "DELETE FROM evaluations WHERE id NOT IN (SELECT DISTINCT evaluation_id FROM evaluation_results)";
            $conn->query($cleanupSql);

            // 3. Delete the actual question
            $stmt2 = $conn->prepare("DELETE FROM questions WHERE id = ?");
            $stmt2->bind_param("i", $id);
            $stmt2->execute();

            // If everything is fine, commit the changes
            $conn->commit();
            return true;
        } catch (Exception $e) {
            // If anything fails, undo everything
            $conn->rollback();
            error_log("Delete Question Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch all users from the directory
     */
    public function getAllUsers($conn)
    {
        return $conn->query("SELECT id, name, first_name, middle_name, last_name, email, role, position, date_hired, project
                     FROM users
                     WHERE role IN ('HR', 'Client', 'Supervisor')
                     ORDER BY role ASC, name ASC");
    }

    public function getAllClients($conn)
    {
        return $conn->query("SELECT
                                id,
                                name,
                                first_name,
                                middle_name,
                                last_name,
                                email,
                                role,
                                position,
                                date_hired,
                                project
                            FROM users
                            WHERE FIND_IN_SET('Client', REPLACE(role, ', ', ','))
                            AND status != 'deleted'
                            ORDER BY name ASC");
    }

    public function getLoginUsers($conn, $userId)
    {
        return $conn->query("SELECT id, name, first_name, middle_name, last_name, email, role, position, date_hired, project
                     FROM users
                     WHERE id = $userId
                     ORDER BY role ASC, name ASC");
    }

    public function getAllEmployees($conn)
    {
        return $conn->query("SELECT
            users.id,
            users.name,
            users.first_name,
            users.middle_name,
            users.last_name,
            users.email,
            users.employee_id,
            users.role,
            users.position,
            users.date_hired,
            users.project,
            CONCAT(
                IF(NULLIF(TRIM(users.last_name), '') IS NOT NULL, CONCAT(TRIM(users.last_name), ', '), ''),
                CONCAT_WS(' ', NULLIF(TRIM(users.first_name), ''), NULLIF(TRIM(users.middle_name), ''))
            ) AS agent_name,
            sup.id AS supervisor_id,
            CONCAT(
                IF(NULLIF(TRIM(sup.last_name), '') IS NOT NULL, CONCAT(TRIM(sup.last_name), ', '), ''),
                CONCAT_WS(' ', NULLIF(TRIM(sup.first_name), ''), NULLIF(TRIM(sup.middle_name), ''))
            ) AS supervisor_name,

            /* Primary/First client ID fallback */
            (
                SELECT cam.client_id
                FROM client_agent_mapping cam
                WHERE cam.agent_id = users.id AND cam.status != 'deleted'
                ORDER BY cam.id ASC
                LIMIT 1
            ) AS client_id,

            /* Concatenated string list of client names */
            (
                SELECT GROUP_CONCAT(
                    CONCAT(
                        IF(NULLIF(TRIM(c.last_name), '') IS NOT NULL, CONCAT(TRIM(c.last_name), ', '), ''),
                        CONCAT_WS(' ', NULLIF(TRIM(c.first_name), ''), NULLIF(TRIM(c.middle_name), ''))
                    )
                    SEPARATOR ', '
                )
                FROM client_agent_mapping cam
                JOIN users c ON cam.client_id = c.id
                WHERE cam.agent_id = users.id AND cam.status != 'deleted'
            ) AS client_name,

            /* Aggregate all assigned clients into a JSON array */
            (
                SELECT IFNULL(
                    CONCAT('[',
                        GROUP_CONCAT(
                            CONCAT(
                                '{', CHAR(34), 'client_id', CHAR(34), ':', c.id,
                                ',', CHAR(34), 'client_name', CHAR(34), ':', CHAR(34),
                                REPLACE(REPLACE(IFNULL(
                                    CONCAT(
                                        IF(NULLIF(TRIM(c.last_name), '') IS NOT NULL, CONCAT(TRIM(c.last_name), ', '), ''),
                                        CONCAT_WS(' ', NULLIF(TRIM(c.first_name), ''), NULLIF(TRIM(c.middle_name), ''))
                                    ), ''
                                ), CHAR(34), CONCAT(CHAR(92), CHAR(34))), CHAR(10), CONCAT(CHAR(92), 'n')),
                                CHAR(34),
                                ',', CHAR(34), 'start_date', CHAR(34), ':', CHAR(34), IFNULL(cam.client_start_date, ''), CHAR(34),
                                '}'
                            )
                            SEPARATOR ','
                        ),
                    ']'),
                    '[]'
                )
                FROM client_agent_mapping cam
                JOIN users c ON cam.client_id = c.id
                WHERE cam.agent_id = users.id AND cam.status != 'deleted'
            ) AS assigned_clients,

            /* Aggregate all questions assigned across client mappings into a JSON array */
            (
                SELECT IFNULL(
                    CONCAT('[',
                        GROUP_CONCAT(
                            DISTINCT CONCAT(
                                '{', CHAR(34), 'question_id', CHAR(34), ':', q.id,
                                ',', CHAR(34), 'question_assignment_id', CHAR(34), ':', qa.id,
                                ',', CHAR(34), 'question', CHAR(34), ':', CHAR(34),
                                REPLACE(REPLACE(IFNULL(q.question_text, ''), CHAR(34), CONCAT(CHAR(92), CHAR(34))), CHAR(10), CONCAT(CHAR(92), 'n')),
                                CHAR(34), '}'
                            )
                            SEPARATOR ','
                        ),
                    ']'),
                    '[]'
                )
                FROM client_agent_mapping cam
                JOIN question_assignments qa ON cam.id = qa.mapping_id
                JOIN questions q ON qa.question_id = q.id
                WHERE cam.agent_id = users.id AND cam.status != 'deleted'
            ) AS assigned_questions

        FROM users
        LEFT JOIN as_agent_mapping AS aam ON users.id = aam.agent_id
        LEFT JOIN users AS sup ON aam.as_id = sup.id
        WHERE FIND_IN_SET('Agent', REPLACE(users.role, ', ', ',')) AND users.status = 'active'
        ORDER BY agent_name, users.role");
    }

    /**
     * logic to add a new user to the system
     */
    public function addUser($conn, $first_name, $middle_name, $last_name, $email, $role, $position, $date_hired, $project, $full_name = null)
    {
        // 1. Check if this email address already exists anywhere in your ledger history
        $check_stmt = $conn->prepare("SELECT id, status FROM users WHERE email = ? LIMIT 1");
        $check_stmt->bind_param("s", $email);
        $check_stmt->execute();

        $user_record = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        // 1. Build out full combined display name safely
        $name = $full_name ?? trim($first_name . ' ' . $last_name);
        $default_pass = password_hash('password123', PASSWORD_DEFAULT);

        // 2. Date Safety Layer: If no date is picked, pass NULL instead of an empty string ""
        // This prevents MySQL strict mode from dropping the insert payload.
        $date_hired = (!empty($date_hired)) ? $date_hired : null;

        if ($user_record) {
            if ($user_record['status'] === 'active') {
                // SCENARIO A: The user is fully active right now. Deny submission.
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'This email address is already bound to an active system profile.']);
                return ['success' => false, 'message' => 'This email address is already bound to an active system profile.'];
            }

            // =========================================================================
            // CASE B: USER IS SOFT-DELETED -> RESTORE AND UPDATE THEM!
            // =========================================================================
            $userId = $user_record['id'];
            $restore_stmt = $conn->prepare("
                UPDATE users
                SET status = 'active',
                    name = ?,
                    first_name = ?,
                    middle_name = ?,
                    last_name = ?,
                    position = ?,
                    role = ?,
                    date_hired = ?,
                    project = ?
                WHERE id = ?
            ");
            $restore_stmt->bind_param("ssssssssi", $name, $first_name, $middle_name, $last_name, $position, $role, $date_hired, $project, $userId);
            $execution = $restore_stmt->execute();
            $restore_stmt->close();

            if ($execution) {
                //check mapping table for any archived properties to restore
                $mapping_stmt = $conn->prepare("SELECT client_id FROM client_agent_mapping WHERE agent_id = ? LIMIT 1");
                $mapping_stmt->bind_param("i", $userId);
                $mapping_stmt->execute();
                $mapping_result = $mapping_stmt->get_result();
                $mapping_stmt->close();
                if ($mapping_result->num_rows > 0) {
                    $mapping = $mapping_result->fetch_assoc();
                    $clientId = $mapping['client_id'];

                    // Restore the mapping
                    $restore_mapping_stmt = $conn->prepare("UPDATE client_agent_mapping SET status = 'active' WHERE agent_id = ?");
                    $restore_mapping_stmt->bind_param("i", $userId);
                    $restore_mapping_stmt->execute();
                    $restore_mapping_stmt->close();
                }
                //evaluations
                $restore_evals_stmt = $conn->prepare("UPDATE evaluations e SET e.status = 'active' WHERE e.agent_id = ?");
                $restore_evals_stmt->bind_param("i", $userId);
                $restore_evals_stmt->execute();
                $restore_evals_stmt->close();
                return [
                    'success' => true,
                    'action'  => 'restored',
                    'id'      => $userId,
                    'message' => 'An archived profile history trail tied to this email address has been safely restored and updated.'
                ];
            } else {
                return ['success' => false, 'message' => 'Failed to restore archived profile properties.'];
            }
        }

        // 3. Prepare statement wrapper
        $stmt = $conn->prepare("INSERT INTO users (employee_id, name, first_name, middle_name, last_name, email, role, position, date_hired, project, password) VALUES ('0',?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        if (!$stmt) {
            // This will trigger if a column name inside your insert query is misspelled
            throw new Exception("SQL Prepare Failed: " . $conn->error);
        }

        // 4. Bind variables safely
        $stmt->bind_param("ssssssssss", $name, $first_name, $middle_name, $last_name, $email, $role, $position, $date_hired, $project, $default_pass);

        // 5. Execute with boolean status capturing response logic
        if ($stmt->execute()) {
            http_response_code(200);
            echo json_encode(['success' => true, 'message' => 'User added successfully.']);
            $stmt->close();
            return ['success' => true, 'action' => 'created', 'inserted_id' => $conn->insert_id]; // Saved completely clean!
        } else {
            // CRITICAL BUG TRACER: If it fails, this grabs the exact error message from MySQL
            $errorMessage = $stmt->error;
            $stmt->close();
            throw new Exception("Database Insert Execution Failed: " . $errorMessage);
        }
    }

    public function addAdminUser($conn, $full_name, $email, $role, $position, $date_hired, $emp_id)
    {
        $check_stmt = $conn->prepare("SELECT id, status FROM users WHERE email = ? LIMIT 1");
        $check_stmt->bind_param("s", $email);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $check_stmt->close();

        if ($check_result->num_rows > 0) {
            $user = $check_result->fetch_assoc();
            if ($user['status'] === 'active') {
                // SCENARIO A: The user is fully active right now. Deny submission.
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'This email address is already bound to an active system profile.']);
                return ['success' => false, 'message' => 'This email address is already bound to an active system profile.'];
            }
            $userId = $user['id'];
            $restore_stmt = $conn->prepare("
                UPDATE users
                SET status = 'active',
                    name = ?,
                    position = ?,
                    role = ?,
                    date_hired = ?,
                    employee_id = ?
                WHERE id = ?
            ");
            $restore_stmt->bind_param("ssssii", $full_name, $position, $role, $date_hired, $emp_id, $userId);
            $execution = $restore_stmt->execute();
            $restore_stmt->close();

            if ($execution) {
                //check mapping table for any archived properties to restore
                $mapping_stmt = $conn->prepare("SELECT client_id FROM client_agent_mapping WHERE client_id = ? LIMIT 1");
                $mapping_stmt->bind_param("i", $userId);
                $mapping_stmt->execute();
                $mapping_result = $mapping_stmt->get_result();
                $mapping_stmt->close();
                if ($mapping_result->num_rows > 0) {
                    $mapping = $mapping_result->fetch_assoc();
                    $clientId = $mapping['client_id'];

                    // Restore the mapping
                    $restore_mapping_stmt = $conn->prepare("UPDATE client_agent_mapping SET status = 'active' WHERE client_id = ?");
                    $restore_mapping_stmt->bind_param("i", $userId);
                    $restore_mapping_stmt->execute();
                    $restore_mapping_stmt->close();
                }
                return [
                    'success' => true,
                    'action'  => 'restored',
                    'id'      => $userId,
                    'message' => 'An archived profile history trail tied to this email address has been safely restored and updated.'
                ];
            } else {
                return ['success' => false, 'message' => 'Failed to restore archived profile properties.'];
            }
        }

        // 1. Sanitize variables and apply safe layout fallback catch routines
    $email = !empty($email) ? filter_var(trim($email), FILTER_SANITIZE_EMAIL) : null;
    $role  = !empty($role) ? trim($role) : 'Agent';

    // Fallback option catches if fields are missing from your form inputs
    $position = !empty($position) ? trim($position) : 'General Staff';
    $project  = !empty($project) ? trim($project) : 'Unassigned';

    if (empty($email)) {
        return ['success' => false, 'message' => 'Validation Failed: Email address field cannot be left blank.'];
    }

    // 2. Build out combined names safely
    $first_name = '---';
    $last_name  = '---';
    $name = !empty($full_name) ? trim($full_name) : trim($first_name . ' ' . $last_name);
    $nameParts = explode(' ', $name);
    $fname = !empty($nameParts[0]) ? $nameParts[0] : $name;

    $default_pass = password_hash('password123', PASSWORD_DEFAULT);

    // 3. SECURE DATE BINDING STRATAGEM
    // Completely omit the column if it's empty to prevent strict mode errors
    if (!empty($date_hired)) {
        $date_formatted = date('Y-m-d H:i:s', strtotime($date_hired));

        $stmt = $conn->prepare("INSERT INTO users (name, first_name, email, role, position, date_hired, password, status, employee_id) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', 0)");
        if (!$stmt) {
            return ['success' => false, 'message' => "SQL Prepare Error: " . $conn->error];
        }
        $stmt->bind_param("sssssss", $name, $fname, $email, $role, $position, $date_formatted, $default_pass);
    } else {
        // Safe fallback loop configuration: column is completely removed so MySQL falls back to DEFAULT NULL automatically
        $stmt = $conn->prepare("INSERT INTO users (name, first_name, email, role, position, password, status, employee_id) VALUES (?, ?, ?, ?, ?, ?, 'active', 0)");
        if (!$stmt) {
            return ['success' => false, 'message' => "SQL Prepare Error: " . $conn->error];
        }
        $stmt->bind_param("ssssss", $name, $fname, $email, $role, $position, $default_pass);
    }

    // 4. Execute operation
    if ($stmt->execute()) {
        $newId = $conn->insert_id;
        $stmt->close();
        return [
            'success' => true,
            'action'  => 'created',
            'id'      => $newId,
            'message' => 'New user profile registered successfully.'
        ];
    } else {
        $errorMessage = $stmt->error;
        $stmt->close();
        return ['success' => false, 'message' => 'Database Execution Failure: ' . $errorMessage];
    }
    }

    public function editUser($conn, $id, $employee_id, $agent_supervisor, $first_name, $middle_name, $last_name, $email, $position, $date_hired, $client_project = null, $full_name = null)
{
    $name = $full_name ?? trim($first_name . ' ' . $last_name);

    $sql = "UPDATE users SET employee_id = ?, name = ?, first_name = ?, middle_name = ?, last_name = ?, email = ?, position = ?, date_hired = ?, project = ? WHERE id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return ['success' => false, 'message' => 'Query preparation failed: ' . $conn->error];
    }

    $stmt->bind_param("issssssssi", $employee_id, $name, $first_name, $middle_name, $last_name, $email, $position, $date_hired, $client_project, $id);

    //Check AS mapping for Agent is exist
    $check_nasmap = $conn->prepare("SELECT id FROM as_agent_mapping WHERE agent_id = ? LIMIT 1");
    $check_nasmap->bind_param("i", $id);
    $check_nasmap->execute();
    $check_nasmap_result = $check_nasmap->get_result();
    $check_nasmap->close();

    if ($check_nasmap_result->num_rows > 0) {
        //insert new supervisor for selected user
        $nasmap = $conn->prepare("UPDATE as_agent_mapping SET as_id = ? WHERE agent_id = ?");
        if (!$nasmap) {
            // This will trigger if a column name inside your insert query is misspelled
            throw new Exception("SQL Prepare Failed: " . $conn->error);
        }
        $nasmap->bind_param("ii", $agent_supervisor, $id);
    }else{
        $nasmap = $conn->prepare("INSERT INTO as_agent_mapping (as_id, agent_id) VALUES (?, ?)");
        if (!$nasmap) {
            // This will trigger if a column name inside your insert query is misspelled
            throw new Exception("SQL Prepare Failed: " . $conn->error);
        }
        $nasmap->bind_param("ii", $agent_supervisor, $id);
    }
    $nasmap->execute();

    // Use try-catch block to catch MySQL duplicate key exceptions safely
    try {
        $result = $stmt->execute();

        // Note: affected_rows can be 0 if the user hits save without modifying any data fields.
        // That should still count as a success, which is why we check $result instead of affected_rows.
        if ($result) {
            $stmt->close();
            return ['success' => true, 'message' => 'User updated successfully.'];
        } else {
            $errorMsg = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => $errorMsg];
        }
    } catch (\Exception $e) {
        $stmt->close();
        return ['success' => false, 'message' => 'Database constraint violation: ' . $e->getMessage()];
    }
}

    public function editAdminUser($conn, $editUserId, $full_name, $first_name, $middle_name, $last_name, $email, $role, $position, $date_hired)
    {

        $sql = "UPDATE users SET name = ?, first_name = ?, middle_name = ?, last_name = ?, email = ?, role = ?, position = ?, date_hired = ? WHERE id = ?";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param("ssssssssi", $full_name, $first_name, $middle_name, $last_name, $email, $role, $position, $date_hired, $editUserId);

        $result = $stmt->execute();
        $stmt->close(); // Good practice to close statements

        return $result;
    }

    /**
     * Logic to remove a user from the system
     */
    public function deleteUser($conn, $targetId)
    {
        // 1. Critical Safety: Never let a user delete themselves
        if ($targetId == $this->user['id']) {
            return false;
        }

        // Start Transaction to ensure no partial data is left behind
        $conn->begin_transaction();

        try {
            // 2. Clear Evaluation Results first (The deepest children)
            // We find results where the user was either the subject (agent) or the judge (evaluator)
            $stmt1 = $conn->prepare("
            UPDATE evaluation_results er
            JOIN evaluations e ON er.evaluation_id = e.id
            SET er.status = 'deleted'
            WHERE e.agent_id = ? OR e.evaluator_id = ?
        ");
            $stmt1->bind_param("ii", $targetId, $targetId);
            $stmt1->execute();

            // 3. Clear Evaluation Headers
            $stmt2 = $conn->prepare("UPDATE evaluations as e SET e.status = 'deleted'  WHERE agent_id = ? OR evaluator_id = ?");
            $stmt2->bind_param("ii", $targetId, $targetId);
            $stmt2->execute();

            // 4. Clear Client-Agent Mappings
            // This ensures the link is broken from both sides (Client side or Agent side)
            $stmt3 = $conn->prepare("DELETE FROM client_agent_mapping WHERE client_id = ? OR agent_id = ?");
            $stmt3->bind_param("ii", $targetId, $targetId);
            $stmt3->execute();

            // 5. Final Step: Delete the User Identity
            $stmt4 = $conn->prepare("UPDATE users SET status = 'deleted' WHERE id = ?");
            $stmt4->bind_param("i", $targetId);
            $stmt4->execute();

            // Commit all deletions
            $conn->commit();
            return true;
        } catch (Exception $e) {
            // If any query fails, rollback the entire process to prevent data corruption
            $conn->rollback();
            error_log("Critical Delete Failure: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Logic to link an agent to a client account
     */
    public function assignAgent($conn, $clientId, $agentId)
    {
        $stmt = $conn->prepare("INSERT INTO client_agent_mapping (client_id, agent_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $clientId, $agentId);
        return $stmt->execute();
    }

    /**
     * Logic to remove a relationship link
     */
    public function removeAssignment($conn, $mappingId)
    {
        $stmt = $conn->prepare("DELETE FROM client_agent_mapping WHERE id = ?");
        $stmt->bind_param("i", $mappingId);
        return $stmt->execute();
    }

    /**
     * Fetch all mappings and group them by Client Name for the UI
     */
    public function getGroupedAssignments($conn)
    {
        // 1. Run the safe, concatenated SQL statement
        $raw = $conn->query("
            SELECT
    cam.id,
    CASE
        WHEN cam.id IS NULL THEN '0000-00-00'
        ELSE cam.client_start_date
    END AS client_start_date,
    CASE
        WHEN cam.id IS NULL THEN 8.00
        ELSE cam.assigned_hours
    END AS assigned_hours,
    CASE
        WHEN cam.id IS NULL THEN 100.00
        ELSE cam.weight_percentage
    END AS weight_percentage,
    c.name AS full_name,
    c.position AS company,
    c.id AS client_id,
    c.email,
    c.first_name,
    c.middle_name,
    c.last_name,
    c.position,
    CONCAT_WS(
        ' ',
        NULLIF(TRIM(c.first_name), ''),
        NULLIF(TRIM(c.middle_name), ''),
        NULLIF(TRIM(c.last_name), '')
    ) AS client_name,
    CONCAT_WS(
        ' ',
        NULLIF(TRIM(a.first_name), ''),
        NULLIF(TRIM(a.middle_name), ''),
        NULLIF(TRIM(a.last_name), '')
    ) AS agent_name,
    COALESCE(a.role, 'Agent') AS role
FROM users c
LEFT JOIN client_agent_mapping cam
    ON c.id = cam.client_id
    AND cam.status != 'deleted'
LEFT JOIN users a
    ON cam.agent_id = a.id
    AND a.status != 'deleted'
WHERE FIND_IN_SET('Client', REPLACE(c.role, ', ', ',')) > 0
    AND c.status != 'deleted'
ORDER BY
    c.first_name ASC,
    a.first_name ASC
                    ");

        $grouped = [];

        // 2. Build a multi-dimensional nested map tree structure
        while ($row = $raw->fetch_assoc()) {
            $clientId = $row['client_name']; // Use the client's name as the master unique group array index identifier

            // If this client hasn't been added to the map index array yet, initialize their details
            if (!isset($grouped[$clientId])) {
                $grouped[$clientId] = [
                    'client_id' => $row['client_id'],
                    'client_name' => $row['client_name'],
                    'first_name' => $row['first_name'],
                    'middle_name' => $row['middle_name'],
                    'last_name' => $row['last_name'],
                    'position'     => $row['position'] ?? 'N/A',
                    'company'     => $row['company'] ?? 'General Corporate',
                    'email'      => $row['email'],
                    'agents'      => [], // Empty list array payload container to stack mapping entries
                    'full_name' => $row['full_name'],
                    'client_start_date' => $row['client_start_date'] ?? 'N/A',
                    'assigned_hours' => $row['assigned_hours'] ?? 'N/A',
                    'weight_percentage' => $row['weight_percentage'] ?? 'N/A'
                ];
            }

            // Push the mapped assigned agents smoothly into this client's specific array stack
            $grouped[$clientId]['agents'][] = [
                'id'         => $row['id'],
                'agent_name' => $row['agent_name'],
                'role'       => $row['role'],
                'client_start_date' => $row['client_start_date'] ?? 'N/A',
                'assigned_hours' => $row['assigned_hours'] ?? 'N/A',
                'weight_percentage' => $row['weight_percentage'] ?? 'N/A'
            ];
        }

        return $grouped;
    }

    /**
     * Fetch users by role for dropdowns
     */
    public function getUserEvaluations($conn, $agentId = null)
    {
        $currentYear = date('Y');
        $stmt = $conn->prepare("SELECT
            u.id,
            u.name,
            u.email,
            u.position,
            u.date_hired,

            /* 1. DYNAMIC TIMELINE SCHEDULER ENGINE */
            CASE
            --     THEN '3rd Month Probationary'
            WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                THEN '3rd Month Probationary'

            -- 2. Greater than 3 Months up to exactly 5 Months from hire date
            WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                THEN '5th Month Regularization'

            -- 3. RECURRING CYCLE FOR REGULAR EMPLOYEES
            ELSE
                CASE
                    -- ANNUAL REVIEW: If they just hit their anniversary (Month 0 to 2)
                    -- OR if they are greater than 6 months past it (Month 7 to 11) approaching the next one.
                    WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2
                    OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                        THEN 'Annual Review'

                    -- MID-YEAR REVIEW: Months 3, 4, 5, and 6 fall cleanly into the Mid-Year block
                    ELSE 'Mid-Year Review'
                END
            END AS current_due_type,

            /* 2. PILLAR FLAGS (Scoped strictly to the current evaluation type context window) */
            MAX(CASE WHEN eval_user.role = 'HR' THEN 1 ELSE 0 END) AS has_hr,
            MAX(CASE WHEN eval_user.role = 'Supervisor' THEN 1 ELSE 0 END) AS has_sup,
            MAX(CASE WHEN eval_user.role = 'Client' THEN 1 ELSE 0 END) AS has_client,

            /* 3. MULTI-LEVEL STATUS LOGIC */
            CASE
                WHEN COUNT(DISTINCT CASE WHEN eval_user.role IN ('HR', 'Client', 'Supervisor') THEN eval_user.role END) = 3
                    THEN 'Completed'
                WHEN COUNT(DISTINCT CASE WHEN eval_user.role IN ('HR', 'Client', 'Supervisor') THEN eval_user.role END) > 0
                    THEN 'In Progress'
                ELSE 'Review Required'
            END AS eval_status

        FROM users u

        /* 4. CRITICAL FIX: The LEFT JOIN filters evaluations dynamically based on the calculated timeline context type.
        This isolates the milestone window so older historical submissions do not break current progress indicators.
        */
        LEFT JOIN evaluations e ON u.id = e.agent_id
            AND YEAR(e.created_at) = $currentYear
            AND e.evaluation_type = CASE
                --     THEN '3rd Month Probationary'
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                    THEN '3rd Month Probationary'

                -- 2. Greater than 3 Months up to exactly 5 Months from hire date
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                    THEN '5th Month Regularization'

                -- 3. RECURRING CYCLE FOR REGULAR EMPLOYEES
                ELSE
                    CASE
                        -- ANNUAL REVIEW: If they just hit their anniversary (Month 0 to 2)
                        -- OR if they are greater than 6 months past it (Month 7 to 11) approaching the next one.
                        WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2
                        OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                            THEN 'Annual Review'

                        -- MID-YEAR REVIEW: Months 3, 4, 5, and 6 fall cleanly into the Mid-Year block
                        ELSE 'Mid-Year Review'
                    END
                END

        LEFT JOIN users eval_user ON e.evaluator_id = eval_user.id
        WHERE u.role = 'Agent' AND u.id = ?
        GROUP BY u.id
        ORDER BY u.name ASC");
        $stmt->bind_param("i", $agentId);
        $stmt->execute();
        return $stmt->get_result();
    }
    public function getUsersByRoles($conn, $role)
{
    $currentYear = date('Y');

    $sql = "SELECT
                u.id,
                u.email,
                u.position,
                u.date_hired,
                u.first_name,
                u.last_name,

                CONCAT(
                    IF(
                        NULLIF(TRIM(u.last_name), '') IS NOT NULL,
                        CONCAT(TRIM(u.last_name), ', '),
                        ''
                    ),
                    CONCAT_WS(
                        ' ',
                        NULLIF(TRIM(u.first_name), ''),
                        NULLIF(TRIM(u.middle_name), '')
                    )
                ) AS agent_name,

                /* All roles assigned to the user */
                u.role AS roles,

                /* Fetch Client Relationship Names Safely */
                MAX(client_user.name) AS client_name,
                cam.client_id,

                /*
                 * Pull evaluation type from the current year's evaluation.
                 * If no evaluation exists, calculate the expected lifecycle.
                 */
                COALESCE(
                    e.evaluation_type,
                    CASE
                        WHEN CURRENT_DATE() <= DATE_SUB(
                            DATE_ADD(u.date_hired, INTERVAL 3 MONTH),
                            INTERVAL 14 DAY
                        )
                            THEN '3rd Month Probationary'

                        WHEN CURRENT_DATE() <= DATE_ADD(
                            u.date_hired,
                            INTERVAL 5 MONTH
                        )
                            THEN '5th Month Regularization'

                        ELSE
                            CASE
                                WHEN (
                                    (
                                        (
                                            YEAR(CURRENT_DATE()) * 12
                                            + MONTH(CURRENT_DATE())
                                        )
                                        -
                                        (
                                            YEAR(u.date_hired) * 12
                                            + MONTH(u.date_hired)
                                        )
                                    ) % 12
                                ) <= 2

                                OR (
                                    (
                                        (
                                            YEAR(CURRENT_DATE()) * 12
                                            + MONTH(CURRENT_DATE())
                                        )
                                        -
                                        (
                                            YEAR(u.date_hired) * 12
                                            + MONTH(u.date_hired)
                                        )
                                    ) % 12
                                ) > 6

                                    THEN 'Annual Review'

                                ELSE 'Mid-Year Review'
                            END
                    END
                ) AS current_due_type,

                /*
                 * Pillar signature flags.
                 *
                 * FIND_IN_SET() allows eval_user.role to contain:
                 * HR
                 * HR,Supervisor
                 * Client,Supervisor
                 * HR,Client,Supervisor
                 */
                MAX(
                    CASE
                        WHEN FIND_IN_SET(
                            'HR',
                            REPLACE(eval_user.role, ', ', ',')
                        ) > 0
                        THEN 1
                        ELSE 0
                    END
                ) AS has_hr,

                MAX(
                    CASE
                        WHEN FIND_IN_SET(
                            'Supervisor',
                            REPLACE(eval_user.role, ', ', ',')
                        ) > 0
                        THEN 1
                        ELSE 0
                    END
                ) AS has_sup,

                MAX(
                    CASE
                        WHEN FIND_IN_SET(
                            'Client',
                            REPLACE(eval_user.role, ', ', ',')
                        ) > 0
                        THEN 1
                        ELSE 0
                    END
                ) AS has_client,

                /*
                 * Evaluation Status
                 */
                CASE

                    /* Situation A: All 3 pillars signed */
                    WHEN
                        MAX(
                            CASE
                                WHEN FIND_IN_SET(
                                    'HR',
                                    REPLACE(eval_user.role, ', ', ',')
                                ) > 0
                                THEN 1
                                ELSE 0
                            END
                        ) = 1

                        AND

                        MAX(
                            CASE
                                WHEN FIND_IN_SET(
                                    'Supervisor',
                                    REPLACE(eval_user.role, ', ', ',')
                                ) > 0
                                THEN 1
                                ELSE 0
                            END
                        ) = 1

                        AND

                        MAX(
                            CASE
                                WHEN FIND_IN_SET(
                                    'Client',
                                    REPLACE(eval_user.role, ', ', ',')
                                ) > 0
                                THEN 1
                                ELSE 0
                            END
                        ) = 1

                        THEN 'Completed'

                    /* Situation B: At least one pillar has signed */
                    WHEN
                        MAX(
                            CASE
                                WHEN FIND_IN_SET(
                                    'HR',
                                    REPLACE(eval_user.role, ', ', ',')
                                ) > 0
                                THEN 1
                                ELSE 0
                            END
                        ) = 1

                        OR

                        MAX(
                            CASE
                                WHEN FIND_IN_SET(
                                    'Supervisor',
                                    REPLACE(eval_user.role, ', ', ',')
                                ) > 0
                                THEN 1
                                ELSE 0
                            END
                        ) = 1

                        OR

                        MAX(
                            CASE
                                WHEN FIND_IN_SET(
                                    'Client',
                                    REPLACE(eval_user.role, ', ', ',')
                                ) > 0
                                THEN 1
                                ELSE 0
                            END
                        ) = 1

                        THEN 'In Progress'

                    /* Situation C: Urgent warning window */
                    WHEN
                        CASE

                            /* 3rd Month Probationary */
                            WHEN
                                CURRENT_DATE() >= DATE_ADD(
                                    u.date_hired,
                                    INTERVAL 2 MONTH
                                )
                                AND
                                CURRENT_DATE() < DATE_SUB(
                                    DATE_ADD(
                                        u.date_hired,
                                        INTERVAL 3 MONTH
                                    ),
                                    INTERVAL 14 DAY
                                )
                                THEN 1

                            /* 5th Month Regularization */
                            WHEN
                                CURRENT_DATE() >= DATE_ADD(
                                    u.date_hired,
                                    INTERVAL 4 MONTH
                                )
                                AND
                                CURRENT_DATE() < DATE_ADD(
                                    u.date_hired,
                                    INTERVAL 5 MONTH
                                )
                                THEN 1

                            /* Regular Employee Reviews */
                            ELSE
                                CASE

                                    /* Annual Review - Month 11 */
                                    WHEN
                                        (
                                            (
                                                YEAR(CURRENT_DATE()) * 12
                                                + MONTH(CURRENT_DATE())
                                            )
                                            -
                                            (
                                                YEAR(u.date_hired) * 12
                                                + MONTH(u.date_hired)
                                            )
                                        ) % 12 = 11
                                        THEN 1

                                    /* Mid-Year Review - Month 5 */
                                    WHEN
                                        (
                                            (
                                                YEAR(CURRENT_DATE()) * 12
                                                + MONTH(CURRENT_DATE())
                                            )
                                            -
                                            (
                                                YEAR(u.date_hired) * 12
                                                + MONTH(u.date_hired)
                                            )
                                        ) % 12 = 5
                                        THEN 1

                                    ELSE 0
                                END
                        END = 1

                        THEN 'Urgent'

                    /* Situation D: Default */
                    ELSE 'Review Required'

                END AS eval_status

            FROM users u

            LEFT JOIN client_agent_mapping cam
                ON u.id = cam.agent_id

            LEFT JOIN users client_user
                ON cam.client_id = client_user.id

            LEFT JOIN evaluations e
                ON u.id = e.agent_id
                AND YEAR(e.created_at) = $currentYear

            LEFT JOIN users eval_user
                ON e.evaluator_id = eval_user.id

            /*
             * IMPORTANT:
             * Qualify role with u.role because there are
             * multiple users table aliases in this query.
             */
            WHERE FIND_IN_SET(
                ?,
                REPLACE(u.role, ', ', ',')
            ) > 0

            AND u.status != 'deleted'

            AND CURRENT_DATE() >= DATE_SUB(
                DATE_ADD(u.date_hired, INTERVAL 3 MONTH),
                INTERVAL 14 DAY
            )

            /*
             * Group by evaluation type so multiple evaluation
             * lifecycle records can appear independently.
             */
            GROUP BY
                u.id
                -- u.email,
                -- u.position,
                -- u.date_hired,
                -- u.first_name,
                -- u.last_name,
                -- u.middle_name,
                -- u.role,
                -- cam.client_id,
                -- e.evaluation_type

            ORDER BY
                agent_name ASC,
                current_due_type DESC";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception(
            "Failed to prepare getUsersByRoles query: " . $conn->error
        );
    }

    $stmt->bind_param("s", $role);

    if (!$stmt->execute()) {
        throw new Exception(
            "Failed to execute getUsersByRoles query: " . $stmt->error
        );
    }

    return $stmt->get_result();
}

    /**
     * Fetch Agents who do NOT have any client assigned to them yet
     */
    public function linkAvailableAgents($conn)
    {
        $query = "SELECT
            a.id,
            CONCAT_WS(', ', NULLIF(TRIM(a.last_name), ''), NULLIF(TRIM(a.first_name), '')) as name,
            COALESCE(SUM(cam.assigned_hours), 0) as total_hours,
            COALESCE(SUM(cam.weight_percentage), 0) as total_weight
        FROM users a
        LEFT JOIN client_agent_mapping cam ON a.id = cam.agent_id AND cam.status != 'deleted'
        LEFT JOIN users c ON cam.client_id = c.id AND c.status != 'deleted'
        WHERE FIND_IN_SET('Agent', a.role) > 0
        AND a.status = 'active'
        GROUP BY a.id, a.last_name, a.first_name
        /* SHOW AS AVAILABLE IF TOTAL HOURS < 8.00 OR TOTAL WEIGHT < 100.00 */
        HAVING total_hours < 8.00
        AND total_weight < 100.00
        ORDER BY name ASC";

        return $conn->query($query);
    }

    /**
     * Calculate the weighted performance score based on role weights:
     * Client: 40%, Supervisor: 40%, HR: 20%
     */
   public function getWeightedPerformance($conn, $agentId, $year, $dueType)
    {
        $query = "SELECT
        u.role,
        u.id AS evaluator_id,
        CONCAT_WS(' ', u.first_name, u.last_name) AS evaluator_name,
        MAX(cam.weight_percentage) AS weight_percentage,
        AVG(sub_computed.calculated_total_score) AS role_avg,
        MAX(e.comments) AS role_comment,
        MAX(e.created_at) AS evaluation_date,

        /* CALCULATES COMBINED CLIENT FINAL SCORE (SUM OF WEIGHT_PERCENTAGE * CALCULATED_TOTAL_SCORE FOR ALL CLIENT EVALUATORS) */
        (
            SELECT SUM(
                c_sub.calculated_total_score *
                CASE
                    WHEN c_cam.weight_percentage > 1
                        THEN (c_cam.weight_percentage / 100.0)
                    ELSE IFNULL(c_cam.weight_percentage, 0)
                END
            )
            FROM evaluations c_e
            JOIN users c_u
                ON c_e.evaluator_id = c_u.id
            AND FIND_IN_SET('Client', c_u.role) > 0

            LEFT JOIN client_agent_mapping c_cam
                ON c_cam.client_id = c_e.evaluator_id
            AND c_cam.agent_id = c_e.agent_id

            JOIN (
                SELECT
                    inner_er.evaluation_id,
                    AVG(inner_cat_avg.cat_score) AS calculated_total_score
                FROM evaluation_results inner_er
                JOIN (
                    SELECT
                        inner_er2.evaluation_id,
                        IFNULL(
                            NULLIF(inner_qa.category, ''),
                            inner_q.category
                        ) AS resolved_cat,
                        AVG(inner_er2.score) AS cat_score
                    FROM evaluation_results inner_er2
                    JOIN questions inner_q
                        ON inner_er2.question_id = inner_q.id
                    JOIN evaluations inner_e2
                        ON inner_er2.evaluation_id = inner_e2.id
                    LEFT JOIN question_assignments inner_qa
                        ON inner_q.id = inner_qa.question_id
                    GROUP BY
                        inner_er2.evaluation_id,
                        resolved_cat
                ) inner_cat_avg
                    ON inner_er.evaluation_id = inner_cat_avg.evaluation_id
                GROUP BY inner_er.evaluation_id
            ) c_sub
                ON c_e.id = c_sub.evaluation_id

            WHERE c_e.agent_id = MAX(e.agent_id)
            AND YEAR(c_e.created_at) = YEAR(MAX(e.created_at))
            AND c_e.evaluation_type = MAX(e.evaluation_type)
            AND c_e.status != 'deleted'
        ) AS client_final_score

    FROM evaluations e
    JOIN users u ON e.evaluator_id = u.id
    LEFT JOIN client_agent_mapping cam
        ON cam.client_id = u.id
       AND cam.agent_id = e.agent_id
    JOIN (
        SELECT
            inner_er.evaluation_id,
            AVG(inner_cat_avg.cat_score) AS calculated_total_score
        FROM evaluation_results inner_er
        JOIN (
            SELECT
                inner_er2.evaluation_id,
                IFNULL(NULLIF(inner_qa.category, ''), inner_q.category) AS resolved_cat,
                AVG(inner_er2.score) AS cat_score
            FROM evaluation_results inner_er2
            JOIN questions inner_q ON inner_er2.question_id = inner_q.id
            JOIN evaluations inner_e2 ON inner_er2.evaluation_id = inner_e2.id
            LEFT JOIN question_assignments inner_qa ON inner_q.id = inner_qa.question_id
            GROUP BY inner_er2.evaluation_id, resolved_cat
        ) inner_cat_avg ON inner_er.evaluation_id = inner_cat_avg.evaluation_id
        GROUP BY inner_er.evaluation_id
    ) sub_computed ON e.id = sub_computed.evaluation_id

    WHERE e.agent_id = ?
    AND YEAR(e.created_at) = ?
    AND e.status != 'deleted'
    AND e.evaluation_type = ?

    GROUP BY u.role, u.id";

        $stmt = $conn->prepare($query);
        $stmt->bind_param("iis", $agentId, $year, $dueType);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return [
                'total' => 'N/A',
                'breakdown' => [
                    'Client' => 'N/A',
                    'Supervisor' => 'N/A',
                    'HR' => 'N/A'
                ],
                'client_sets' => [],
                'comments' => []
            ];
        }

        $clients = [];
        $internalSums = ['Supervisor' => 0, 'HR' => 0, 'Admin' => 0];
        $internalCounts = ['Supervisor' => 0, 'HR' => 0, 'Admin' => 0];
        $roleComments = ['Client' => [], 'Supervisor' => [], 'HR' => [], 'Admin' => []];

       while ($row = $result->fetch_assoc()) {
            $role = trim($row['role'] ?? '');
            $score = (float)$row['role_avg'];
            $name = trim($row['evaluator_name']);
            $comment = trim($row['role_comment']);
            $weight_percentage = (float)$row['weight_percentage'];
            $client_final_score = (float)$row['client_final_score'];

            // Convert comma-separated roles into an array
            // Supports:
            // Client
            // Client, Supervisor
            // Client,Supervisor
            // HR, Client, Supervisor
            $roles = array_filter(
                array_map('trim', explode(',', $role))
            );

            if (!empty($comment)) {
                $roleComments[$role][] = $comment;
            }

            /*
            * CLIENT
            *
            * True when role contains Client:
            * Client
            * Client, Supervisor
            * HR, Client
            * HR, Client, Supervisor
            */
            if (in_array('Client', $roles, true)) {

                // Keep each client separated for individual datasets
                $clients[] = [
                    'evaluator_id' => $row['evaluator_id'],
                    'evaluator_name' => $name,
                    'score' => $score,
                    'comment' => $comment,
                    'weight' => $weight_percentage,
                    'evaluation_date' => $row['evaluation_date'],
                    'final_score' => $client_final_score
                ];

            } else {

                /*
                * INTERNAL ROLES
                *
                * If the user has multiple internal roles, process each role
                * individually.
                *
                * Example:
                * HR, Supervisor
                *
                * The score will be added to both HR and Supervisor.
                */
                foreach ($roles as $individualRole) {

                    if (isset($internalSums[$individualRole])) {
                        $internalSums[$individualRole] += $score;
                        $internalCounts[$individualRole]++;
                    }
                }
            }
        }

        // Shared internal scores (Supervisor/Admin and HR)
        $supAvg = max(
            $internalCounts['Supervisor'] > 0 ? ($internalSums['Supervisor'] / $internalCounts['Supervisor']) : 0,
            $internalCounts['Admin'] > 0 ? ($internalSums['Admin'] / $internalCounts['Admin']) : 0
        );
        $hrAvg = $internalCounts['HR'] > 0 ? ($internalSums['HR'] / $internalCounts['HR']) : 0;

        // Build per-client evaluation sets (Client 1 + Sup + HR, Client 2 + Sup + HR, etc.)
        $clientSets = [];
        foreach ($clients as $index => $client) {
            $cScore = $client['score'];

            // Weighting formula per client set (40% Client, 20% Supervisor/Admin, 40% HR)
            $weightedTotal = ($cScore * 0.40) + ($supAvg * 0.20) + ($hrAvg * 0.40);

            $clientSets[] = [
                'client_label' => $client['evaluator_name'],
                'client_id' => $client['evaluator_id'],
                'total_weighted' => number_format($weightedTotal, 2),
                'breakdown' => [
                    'Client' => number_format($cScore, 2),
                    'Supervisor' => number_format($supAvg, 2),
                    'HR' => number_format($hrAvg, 2)
                ],
                'client_comment' => $client['comment'],
                'final_score' => number_format($client['final_score'], 2)
            ];
        }

        // Global aggregated calculation across all clients
        $clientScores = array_column($clients, 'score');
        $overallClientAvg = count($clientScores) > 0 ? (array_sum($clientScores) / count($clientScores)) : 0;
        $overallWeighted = ($overallClientAvg * 0.40) + ($supAvg * 0.20) + ($hrAvg * 0.40);

        $finalComments = [];
        foreach ($roleComments as $r => $commentsArr) {
            $finalComments[$r] = !empty($commentsArr) ? implode(" | ", $commentsArr) : 'No comments provided.';
        }

        return [
            'total' => number_format($overallWeighted, 2),
            'breakdown' => [
                'Client' => number_format($overallClientAvg, 2),
                'Supervisor' => number_format($supAvg, 2),
                'HR' => number_format($hrAvg, 2)
            ],
            'client_sets' => $clientSets,
            'comments' => $finalComments
        ];
    }

    /**
     * Security check: Can the user delete this evaluation?
     */
    public function canDeleteEvaluation($conn, $evaluationId)
    {
        $stmt = $conn->prepare("SELECT id FROM evaluations WHERE id = ? AND evaluator_id = ?");
        $stmt->bind_param("ii", $evaluationId, $this->user['id']);
        $stmt->execute();
        return $stmt->get_result()->num_rows > 0;
    }

    /**
     * Delete specific evaluation and its results
     */
    public function deleteEvaluationEntry($conn, $evaluationId)
    {
        if (!$this->canDeleteEvaluation($conn, $evaluationId)) return false;

        $conn->begin_transaction();
        try {
            // Delete child results first
            $stmt1 = $conn->prepare("DELETE FROM evaluation_results WHERE evaluation_id = ?");
            $stmt1->bind_param("i", $evaluationId);
            $stmt1->execute();

            // Delete parent evaluation record
            $stmt2 = $conn->prepare("DELETE FROM evaluations WHERE id = ?");
            $stmt2->bind_param("i", $evaluationId);
            $stmt2->execute();

            $conn->commit();
            return true;
        } catch (Exception $e) {
            $conn->rollback();
            return false;
        }
    }

    public function getAssignedQuestions($conn, $agentId, $clientId)
    {
        $role = $this->user['role'];

        // This query fetches:
        // 1. General questions for the user's role
        // 2. Global questions (All)
        // 3. Questions specifically linked to THIS Client-Agent relationship
        $query = "SELECT DISTINCT q.* FROM questions q
              LEFT JOIN question_assignments qa ON q.id = qa.question_id
              LEFT JOIN client_agent_mapping cam ON qa.mapping_id = cam.id
              WHERE q.target_role = ?
              OR q.target_role = 'All'
              OR (cam.client_id = ? AND cam.agent_id = ?)";

        $stmt = $conn->prepare($query);
        $stmt->bind_param("sii", $role, $clientId, $agentId);
        $stmt->execute();
        return $stmt->get_result();
    }

    // Method for Admin to save the mapping
    public function saveQuestionMapping($conn, $questionId, $mappingId)
    {
        $stmt = $conn->prepare("INSERT IGNORE INTO question_assignments (question_id, mapping_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $questionId, $mappingId);
        return $stmt->execute();
    }

    /**
     * Fetch all active custom question-to-pair assignments
     */
    public function getActiveQuestionAssignments($conn)
    {
        $query = "SELECT qa.id as assignment_id, qa.mapping_id, q.question_text, c.name as client_name, a.name as agent_name, q.id as question_id
              FROM question_assignments qa
              JOIN questions q ON qa.question_id = q.id
              JOIN client_agent_mapping cam ON qa.mapping_id = cam.id
              JOIN users c ON cam.client_id = c.id
              JOIN users a ON cam.agent_id = a.id
              WHERE c.status = 'active'  AND cam.status != 'deleted'
              ORDER BY c.name ASC, a.name ASC"; // Order by client first
        return $conn->query($query);
    }

    public function getActiveQuestionAssignmentsForUser($conn, $agentId, $clientId)
    {
        $query = "SELECT qa.id as assignment_id, qa.mapping_id, q.question_text, c.name as client_name, a.name as agent_name, q.id as question_id
              FROM question_assignments qa
              JOIN questions q ON qa.question_id = q.id
              JOIN client_agent_mapping cam ON qa.mapping_id = cam.id
              JOIN users c ON cam.client_id = c.id
              JOIN users a ON cam.agent_id = a.id
              WHERE cam.agent_id = ? AND cam.client_id = ?
              ORDER BY c.name ASC, a.name ASC"; // Order by client first
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $agentId, $clientId);

        $stmt->execute();

        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Remove a specific question assignment
     */
    public function unlinkQuestion($conn, $assignmentId)
    {
        $stmt = $conn->prepare("DELETE FROM question_assignments WHERE id = ?");
        $stmt->bind_param("i", $assignmentId);
        return $stmt->execute();
    }

    public function getDashboardStats($conn, $userId, $role)
    {
        $currentYear = date('Y');
        $stats = [
            'total' => 0,
            'pending' => 0,
            'completed' => 0,
            'urgent' => [
                'count_urgent' => 0,
                'count_completed' => 0,
                'count_in_progress' => 0,
                'count_review_required' => 0
            ],
            'probation_3rd_count' => 0,     // Total active agents due for 3rd Month right now
            'regularization_5th_count' => 0  // Total active agents due for 5th Month right now
        ];

        // Core dynamic string formula representing our timeline scheduler logic
        $milestoneCondition = "CASE
            WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                THEN '3rd Month Probationary'
            WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                THEN '5th Month Regularization'
            ELSE
                CASE
                    WHEN (((YEAR(CURRENT_DATE()) * 12 + MONTH(CURRENT_DATE())) - (YEAR(u.date_hired) * 12 + MONTH(u.date_hired))) % 12) <= 2
                      OR (((YEAR(CURRENT_DATE()) * 12 + MONTH(CURRENT_DATE())) - (YEAR(u.date_hired) * 12 + MONTH(u.date_hired))) % 12) > 6
                        THEN 'Annual Review'
                    ELSE 'Mid-Year Review'
                END
        END";

        // 🔥 REVISION NOTE: Base query evaluates the unrolled multi-lifecycle roadmap matrix
        // By pulling evaluation type categories from database records or current timelines, it gets accurate aggregated indexes
        $baseSummarySql = "
            SELECT
                u.id AS agent_id,
                COALESCE(e.evaluation_type, $milestoneCondition) AS cycle_type,
                COUNT(DISTINCT CASE WHEN eval_user.role IN ('HR', 'Client', 'Supervisor') THEN eval_user.role END) AS signature_count,
                CASE
                    WHEN CURRENT_DATE() >= DATE_ADD(u.date_hired, INTERVAL 2 MONTH)
                    AND CURRENT_DATE() < DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                        THEN 1
                    WHEN CURRENT_DATE() >= DATE_ADD(u.date_hired, INTERVAL 4 MONTH)
                    AND CURRENT_DATE() < DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                        THEN 1
                    ELSE
                        CASE
                            WHEN (((YEAR(CURRENT_DATE()) * 12 + MONTH(CURRENT_DATE())) - (YEAR(u.date_hired) * 12 + MONTH(u.date_hired))) % 12) = 11 THEN 1
                            WHEN (((YEAR(CURRENT_DATE()) * 12 + MONTH(CURRENT_DATE())) - (YEAR(u.date_hired) * 12 + MONTH(u.date_hired))) % 12) = 5  THEN 1
                            ELSE 0
                        END
                END AS is_urgent
            FROM users u
            " . ($role === 'Client' ? "INNER JOIN client_agent_mapping cam ON u.id = cam.agent_id" : "") . "
            LEFT JOIN evaluations e ON u.id = e.agent_id AND YEAR(e.created_at) = ?
            LEFT JOIN users eval_user ON e.evaluator_id = eval_user.id
            WHERE u.role = 'Agent' AND u.status != 'deleted'
              AND CURRENT_DATE() >= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
              " . ($role === 'Client' ? "AND cam.client_id = ?" : "") . "
            GROUP BY u.id, cycle_type
        ";

        // Execute global matrix breakdown extraction loop
        $stmt = $conn->prepare($baseSummarySql);
        if ($role === 'Client') {
            $stmt->bind_param("ii", $currentYear, $userId);
        } else {
            $stmt->bind_param("i", $currentYear);
        }
        $stmt->execute();
        $rowsResult = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Initialize state totals trackers
        $totalLifecycles = 0;
        $completedLifecycles = 0;
        $pendingLifecycles = 0;

        $countUrgent = 0;
        $countCompleted = 0;
        $countInProgress = 0;
        $countReviewRequired = 0;

        $p3Count = 0;
        $r5Count = 0;

        // Loop through unrolled multi-lifecycle tracks to calculate stats accordingly
        foreach ($rowsResult as $row) {
            $totalLifecycles++;
            $sigCount = (int)$row['signature_count'];
            $isUrgentFlag = (int)$row['is_urgent'];
            $cType = $row['cycle_type'];

            // Populate specific timeline tracking counters
            if ($cType === '3rd Month Probationary') $p3Count++;
            if ($cType === '5th Month Regularization') $r5Count++;

            // Evaluate statuses mapping variables parameters matching list loops logic
            if ($sigCount === 3) {
                $completedLifecycles++;
                $countCompleted++;
            } else {
                $pendingLifecycles++;
                if ($sigCount > 0) {
                    $countInProgress++;
                } else {
                    if ($isUrgentFlag === 1) {
                        $countUrgent++;
                    } else {
                        $countReviewRequired++;
                    }
                }
            }
        }

        // Apply calculated scores payload back into the reference array structure parameters
        $stats['total'] = $totalLifecycles;
        $stats['completed'] = $completedLifecycles;
        $stats['pending'] = $pendingLifecycles;
        $stats['probation_3rd_count'] = $p3Count;
        $stats['regularization_5th_count'] = $r5Count;

        // Format dynamic nested sub-properties to feed Tailwind stat layout cards
        $urgentOutput = [
            'count_urgent' => $countUrgent,
            'count_completed' => $countCompleted,
            'count_in_progress' => $countInProgress,
            'count_review_required' => $countReviewRequired
        ];

        return [$stats, $urgentOutput];
    }
    /**
     * Fetches questions for a specific agent's role,
     * strictly ordered by category for grouped display.
     */
    public function getRoleQuestionsGrouped($conn, $role)
    {
        // 1. Identify the agent's role
        // $roleSql = "SELECT position FROM users WHERE id = ? LIMIT 1";
        // $stmt = $conn->prepare($roleSql);
        // $stmt->bind_param("i", $agentId);
        // $stmt->execute();
        // $agent = $stmt->get_result()->fetch_assoc();
        // $position = $agent['position'] ?? 'All';

        // 2. Fetch questions matching that position, ordered by Category
        $sql = "SELECT id, category, question_text, description
            FROM questions
            WHERE target_role = ? OR target_role = 'All'
            ORDER BY category ASC, id ASC";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $role);
        $stmt->execute();

        return $stmt->get_result();
    }
    public function updateSelfProfile($conn, $userId, $first_name, $middle_name, $last_name, $email, $password = '')
    {
        if ($password === '' || $password === null) {
            // If password is empty, we don't want to update it
            $name = trim($first_name . ' ' . $middle_name . ' ' . $last_name);
            $stmt = $conn->prepare("UPDATE users SET name = ?, first_name = ?, middle_name = ?, last_name = ?, email = ? WHERE id = ?");
            $stmt->bind_param("sssssi", $name, $first_name, $middle_name, $last_name, $email, $userId);
            return $stmt->execute();
        }

        $name = trim($first_name . ' ' . $middle_name . ' ' . $last_name);
        $stmt = $conn->prepare("UPDATE users SET name = ?, first_name = ?, middle_name = ?, last_name = ?, email = ?, password = ? WHERE id = ?");
        $stmt->bind_param("ssssssi", $name, $first_name, $middle_name, $last_name, $email, $password, $userId);
        return $stmt->execute();
    }
    public function updateSelfProfilePassword($conn, $userId, $password)
    {
        if ($password === '' || $password === null) {
            // If password is empty, we don't want to update it
            return false; // No update needed, but not a failure
        }
        $password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $password, $userId);
        return $stmt->execute();
    }

    /**
     * Handles the generation of a password reset token
     */
    public function requestPasswordReset($conn, $email)
    {
        // 1. Sanitize input
        $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);

        // 2. Check if user exists
        $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if (!$user) {
            // Security Tip: Don't reveal if the email exists.
            // We return true so the UI shows the "Success" message regardless.
            return true;
        }

        // 3. Generate a secure random token
        $token = bin2hex(random_bytes(32));

        // 4. Set expiration (1 hour from now)
        $expires = date("Y-m-d H:i:s", strtotime('+1 hour'));

        // 5. Save to database
        $updateStmt = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
        $updateStmt->bind_param("ssi", $token, $expires, $user['id']);

        if ($updateStmt->execute()) {
            // 6. Send the Email
            return $this->sendResetEmail($email, $user['name'], $token);
        }

        return "System Error: Unable to initialize recovery protocol.";
    }

    //Custom function for selecting mapping ID based on agent ID
    public function getMappingId($conn, $agentId)
    {
        // 1. Prepare the query using CONCAT_WS to handle middle names cleanly if they are empty
        $stmt = $conn->prepare("
            SELECT
                cam.id as mapping_id,
                CONCAT_WS(' ', NULLIF(TRIM(c.first_name), ''), NULLIF(TRIM(c.middle_name), ''), NULLIF(TRIM(c.last_name), '')) as client_name,
                CONCAT_WS(' ', NULLIF(TRIM(a.first_name), ''), NULLIF(TRIM(a.middle_name), ''), NULLIF(TRIM(a.last_name), '')) as agent_name
            FROM client_agent_mapping cam
            JOIN users c ON cam.client_id = c.id
            JOIN users a ON cam.agent_id = a.id
            WHERE cam.agent_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            return null;
        }

        // 2. Bind parameters and execute
        $stmt->bind_param("i", $agentId);
        $stmt->execute();

        // 3. Fetch data row response payload array
        $get_result = $stmt->get_result();
        $result = $get_result ? $get_result->fetch_assoc() : null;

        // 4. CRITICAL: Close statement tracking descriptor to clear server resources
        $stmt->close();

        // 5. Return the map row integer if it exists
        return $result ? (int)$result['mapping_id'] : null;
    }

    /**
     * Internal helper to send the physical email
     */
    private function sendResetEmail($email, $name, $token)
    {
        require_once './phpmailer/Exception.php';
        require_once './phpmailer/PHPMailer.php';
        require_once './phpmailer/SMTP.php';

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
        $fullUrl = $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

        // Output example: https://example.com/my-project/index.php?tab=employee


        $mail = $this->getMailer();

        $mail->addAddress($email, $name);

        // --- EMAIL CONTENT DATA INJECTION ---
        $mail->isHTML(true);
        $mail->Subject = "Password Reset Request | AoV Evaluation";

        $resetLink = $this->getBaseUrl() . "/api/reset_password.php?token=" . $token;

        $mail->Body = "
        <html>
        <body style='font-family: sans-serif; color: #333;'>
            <div style='max-width: 600px; margin: auto; border: 1px solid #eee; padding: 20px;'>
                <h2 style='color: #4f46e5;'>ESPC Evaluation - Password Recovery</h2>
                <p>Hi {$name},</p>
                <p>We received a request to reset your evaluation system password. Click the button below to proceed:</p>
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$resetLink}' style='background: #1e293b; color: white; padding: 12px 25px; text-decoration: none; border-radius: 10px; font-weight: bold; font-size: 14px;'>Reset My Password</a>
                </div>
                <p style='font-size: 11px; color: #999;'>This link will expire in 1 hour. If you did not request this, please ignore this email.</p>
            </div>
        </body>
        </html>";

        // Fallback fallback text variant for plain terminals
        $mail->AltBody = "Hello {$name}. Reset your evaluation password by loading this secure link: {$resetLink}";

        // If using a local dev server, mail() might not work without configuration.
        // In production, use PHPMailer or a service like SendGrid.
        // return @mail($email, $subject, $message, $headers) ? true : "Mail delivery failed.";
        // 4. Dispatch the token
        $mail->send();
        return true;
    }

    /**
     * Finalizes the password reset process by validating the token
     * and updating the database with the new hashed password.
     */
    public function resetPassword($conn, $token, $newPassword)
    {
        // 1. Verify the token exists and has not expired yet
        // Using NOW() directly in the query for accurate server-side timing
        $sql = "SELECT id FROM users
            WHERE reset_token = ?
            AND reset_expires > NOW()
            LIMIT 1";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if (!$user) {
            return "The recovery link is invalid or has expired. Please request a new one.";
        }

        // 2. Hash the new password for secure storage
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

        // 3. Update the password and NULLify the token fields
        // This prevents the same token from being used twice (Replay Attack protection)
        $updateSql = "UPDATE users
                  SET password = ?,
                      reset_token = NULL,
                      reset_expires = NULL
                  WHERE id = ?";

        $updateStmt = $conn->prepare($updateSql);
        $updateStmt->bind_param("si", $hashedPassword, $user['id']);

        if ($updateStmt->execute()) {
            return true; // Success
        } else {
            return "Database error: Failed to update credentials.";
        }
    }

    // 1. Check if the Client department has already locked in a submission for this cycle year
    public function clientEvalCheck($conn, $agentId, $manualCycle = null)
    {
        $currentYear = date('Y');
        if (!empty($manualCycle) || $manualCycle != null) {
            $milestoneCondition = "'" . $conn->real_escape_string($manualCycle) . "'";
            // $currentYear = 2025; // Adjusted to check the previous year for manual cycles
            $clientEvalCheck = $conn->prepare("
                SELECT e.id
                FROM evaluations e
                JOIN users ev ON e.evaluator_id = ev.id
                WHERE e.agent_id = ?
                AND ev.role = 'Client'
                AND e.evaluation_year = ?
                AND e.evaluation_type = $milestoneCondition
                LIMIT 1
            ");
            $clientEvalCheck->bind_param("is", $agentId, $currentYear);
            $clientEvalCheck->execute();
            return $clientEvalCheck->get_result()->num_rows > 0;
        }


        $clientEvalCheck = $conn->prepare("
            SELECT e.id
            FROM evaluations e
            JOIN users ev ON e.evaluator_id = ev.id
            WHERE e.agent_id = ?
            AND ev.role = 'Client'
            AND e.evaluation_year = ?
            LIMIT 1
        ");
        $clientEvalCheck->bind_param("is", $agentId, $currentYear);
        $clientEvalCheck->execute();
        return $clientEvalCheck->get_result()->num_rows > 0;
    }

    // 2. Fallback: If not completed, look for an active, unexpired token link
    public function getClientToken($conn, $agentId)
    {
        $tokenCheck = $conn->prepare("
            SELECT secure_token
            FROM client_agent_mapping
            WHERE agent_id = ?
              AND secure_token IS NOT NULL
              AND (token_expires_at IS NULL OR token_expires_at >= NOW())
            LIMIT 1
        ");
        $tokenCheck->bind_param("i", $agentId);
        $tokenCheck->execute();
        $tokenResult = $tokenCheck->get_result()->fetch_assoc();
        return $tokenResult;
    }

    public function getClientLists($conn)
    {
        $clientList = $conn->prepare("
            SELECT id, name, email
            FROM users
            WHERE role = 'Client' AND status = 'active'
        ");
        $clientList->execute();
        // Fetch all matching rows as a multidimensional associative array
        $tokenResult = $clientList->get_result()->fetch_all(MYSQLI_ASSOC);
        return $tokenResult;
    }

    public function getAgentAttendanceAssessment($conn, $selectedAgentId, $manualCycle = null)
    {
        if (!empty($manualCycle)) {
            $milestoneCondition = "'" . $conn->real_escape_string($manualCycle) . "'";

            $startBoundaryExpression = "CASE
                    WHEN $milestoneCondition = '3rd Month Probationary'
                        THEN STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d')
                    WHEN $milestoneCondition = '5th Month Regularization'
                        THEN STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d')
                    ELSE
                        STR_TO_DATE(CONCAT(YEAR(CURRENT_DATE()) - 1, '-', LPAD(MONTH(u.date_hired), 2, '0'), '-01'), '%Y-%m-%d')
                END";

            // FIXED: Replaced nested evaluation logic to correctly cap Mid-Year intervals at 5 months (6 months total)
            $endBoundaryExpression = "CASE
                    WHEN $milestoneCondition = '3rd Month Probationary' THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 2 MONTH))
                    WHEN $milestoneCondition = '5th Month Regularization' THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 4 MONTH))
                    WHEN $milestoneCondition = 'Mid-Year Review' THEN LAST_DAY(DATE_ADD(($startBoundaryExpression), INTERVAL 5 MONTH))
                    ELSE LAST_DAY(DATE_ADD(($startBoundaryExpression), INTERVAL 11 MONTH))
                END";
        } else {
            $milestoneCondition = "CASE
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY) THEN '3rd Month Probationary'
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH) THEN '5th Month Regularization'
                ELSE CASE WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2 OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6 THEN 'Annual Review' ELSE 'Mid-Year Review' END
            END";

            $startBoundaryExpression = "CASE
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                    THEN STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d')
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                    THEN STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d')
                ELSE
                    STR_TO_DATE(
                        CONCAT(
                            CASE
                                WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2 OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                                    THEN YEAR(CURRENT_DATE()) - 1
                                ELSE YEAR(DATE_SUB(CURRENT_DATE(), INTERVAL 5 MONTH))
                            END,
                            '-',
                            LPAD(MONTH(u.date_hired), 2, '0'),
                            '-01'
                        ),
                        '%Y-%m-%d'
                    )
            END";

            // FIXED: Tied auto-detection caps to dynamically adjust between 5 and 11 month limits based on the computed timeframe type
            $endBoundaryExpression = "CASE
                WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 2 MONTH))
                WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                    THEN LAST_DAY(DATE_ADD(STR_TO_DATE(DATE_FORMAT(u.date_hired, '%Y-%m-01'), '%Y-%m-%d'), INTERVAL 4 MONTH))
                ELSE
                    CASE
                        WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2 OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                            THEN LAST_DAY(DATE_ADD(($startBoundaryExpression), INTERVAL 11 MONTH))
                        ELSE
                            LAST_DAY(DATE_ADD(($startBoundaryExpression), INTERVAL 5 MONTH))
                    END
            END";
        }

        // 1. Fetch metadata parameters
        $baseQuery = $conn->prepare("
            SELECT
                u.id AS user_id, u.name, u.date_hired, employee_id,
                ($milestoneCondition) AS current_evaluation_period,
                ($startBoundaryExpression) AS covered_start_date,
                ($endBoundaryExpression) AS covered_end_date,
                (PERIOD_DIFF(DATE_FORMAT(($endBoundaryExpression), '%Y%m'), DATE_FORMAT(($startBoundaryExpression), '%Y%m')) + 1) AS total_months_span
            FROM users u
            WHERE u.id = ? AND u.status != 'deleted'
        ");
        $baseQuery->bind_param("i", $selectedAgentId);
        $baseQuery->execute();
        $metaData = $baseQuery->get_result()->fetch_assoc();
        $baseQuery->close();

        if (!$metaData) { return null; }

        $totalMonths = (int)$metaData['total_months_span'];
        if ($totalMonths <= 0) { $totalMonths = 1; }

        $getScoreByOccurrences = function($count) {
            if ($count == 0) return 100;
            if ($count == 1) return 95;
            if ($count == 2) return 90;
            if ($count == 3) return 85;
            if ($count == 4) return 80;
            if ($count == 5) return 75;
            return 70;
        };

        // 2. Initialize matrix setup cleanly
        $categories = ['L' => 'tardiness', 'A' => 'absences', 'HDL*' => 'half_day', 'UT' => 'undertime'];
        $matrix = [];
        foreach ($categories as $code => $key) {
            for ($m = 1; $m <= $totalMonths; $m++) {
                $matrix[$key][$m] = 100;
            }
        }

        // 3. Collect logs grouped by sub-table elements
        $logsQuery = $conn->prepare("
            SELECT
                dai.infraction_type,
                PERIOD_DIFF(DATE_FORMAT(dal.log_date, '%Y%m'), DATE_FORMAT(?, '%Y%m')) AS month_index,
                COUNT(*) AS occurrence_count
            FROM daily_attendance_infractions dai
            JOIN daily_attendance_logs dal ON dai.attendance_log_id = dal.id
            WHERE dal.user_id = ?
            AND dal.log_date >= ?
            AND dal.log_date <= ?
            GROUP BY dai.infraction_type, month_index;
        ");

        // 🔥 FIX: Changed second parameter from $metaData['user_id'] to $selectedAgentId
        $logsQuery->bind_param("siss", $metaData['covered_start_date'], $metaData['employee_id'], $metaData['covered_start_date'], $metaData['covered_end_date']);
        $logsQuery->execute();
        $logsResult = $logsQuery->get_result();

        // FIXED: Changed references from $row['attendance_status'] to the correctly fetched $row['infraction_type'] field
        while ($row = $logsResult->fetch_assoc()) {
            $mIdx = (int)$row['month_index'] + 1;
            if ($mIdx >= 1 && $mIdx <= $totalMonths) {
                $statusStr = $row['infraction_type'];
                if (isset($categories[$statusStr])) {
                    $catKey = $categories[$statusStr];
                    $matrix[$catKey][$mIdx] = $getScoreByOccurrences((int)$row['occurrence_count']);
                }
            }
        }
        $logsQuery->close();

        // 4. Compute composite averages
        $metaData['matrix'] = $matrix;
        $metaData['lateness_score']  = round(array_sum($matrix['tardiness']) / $totalMonths, 2);
        $metaData['absence_score']   = round(array_sum($matrix['absences']) / $totalMonths, 2);
        $metaData['half_day_score']  = round(array_sum($matrix['half_day']) / $totalMonths, 2);
        $metaData['undertime_score'] = round(array_sum($matrix['undertime']) / $totalMonths, 2);

        $metaData['attendance_rating'] =
            ($metaData['lateness_score']  * 0.30) +
            ($metaData['absence_score']   * 0.50) +
            ($metaData['half_day_score']  * 0.10) +
            ($metaData['undertime_score'] * 0.10)
        ;

        return $metaData;
    }

    // =========================================================================
    // LIVE EXAMPLE COMPUTATION RUN
    // =========================================================================
    // Example scenario: An agent has 1 Absence, 3 Latenesses, 0 Undertimes, and 2 Half Days
    // $rawLogs = [
    //     'absences'   => 1, // Score: 95
    //     'lateness'   => 3, // Score: 85
    //     'undertimes' => 0, // Score: 100
    //     'half_days'  => 2  // Score: 90
    // ];

    // $result = calculateWeightedAttendanceScore(
    //     $rawLogs['absences'],
    //     $rawLogs['lateness'],
    //     $rawLogs['undertimes'],
    //     $rawLogs['half_days']
    // );

    // // Output: 92.5%
    // echo "Final Attendance Score: " . $result['final_percentage'] . "%";

    public function checkHrEvaluationExists($conn, $agentId, $evaluationType) {
        $stmt = $conn->prepare("
            SELECT e.id
            FROM evaluations e
            JOIN users u_agent
                ON e.agent_id = u_agent.id
            JOIN users u_evaluator
                ON e.evaluator_id = u_evaluator.id
            WHERE e.agent_id = ?
                AND FIND_IN_SET('Agent', REPLACE(u_agent.role, ', ', ',')) > 0
                AND FIND_IN_SET('HR', REPLACE(u_evaluator.role, ', ', ',')) > 0
                AND e.evaluation_type = ?
            LIMIT 1;
        ");
        $stmt->bind_param("is", $agentId, $evaluationType);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->num_rows > 0;
    }

    /**
     * Factory method to instantiate and pre-configure a PHPMailer instance with unified server settings.
     * * @return \PHPMailer\PHPMailer\PHPMailer
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function getMailer()
    {
        // Ensure the class files are available (PHPMailer class files must be loaded before instantiating)
        // If they aren't loaded globally elsewhere, you can uncomment the lines below:
        // require_once __DIR__ . '/../phpmailer/Exception.php';
        // require_once __DIR__ . '/../phpmailer/PHPMailer.php';
        // require_once __DIR__ . '/../phpmailer/SMTP.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        // --- SERVER SMTP CONFIGURATIONS ---
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'support.d@agentsofvalue.com';
        $mail->Password   = 'nhpi jzbi bzhr pzeh';
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Standardized global defaults (Can be overridden dynamically per-script after loading)
        $mail->setFrom('support.d@agentsofvalue.com', 'AoV Evaluation');
        $mail->addReplyTo('support.d@agentsofvalue.com', 'HR Support');
        $mail->isHTML(true);

        return $mail;
    }

    //client evaluation submit
    /**
     * Local storage placeholder property for handling runtime pipeline exception messages
     */
    private $lastError = '';

    public function getLastError() {
        return $this->lastError;
    }

    public function lookupSecureClientToken($conn, $token) {
        $lookup = $conn->prepare("
            SELECT cam.client_id, cam.agent_id
            FROM client_agent_mapping cam
            WHERE cam.secure_token = ?
              AND (cam.token_expires_at IS NULL OR cam.token_expires_at >= NOW())
            LIMIT 1
        ");
        $lookup->bind_param("s", $token);
        $lookup->execute();
        $data = $lookup->get_result()->fetch_assoc();
        $lookup->close();
        return $data;
    }

    public function checkDuplicateClientEvaluation($conn, $agentId, $clientId, $role, $dueType, $year) {
        $check = $conn->prepare("SELECT e.id FROM evaluations e JOIN users u ON e.evaluator_id = u.id WHERE e.agent_id = ? AND e.evaluator_id = ? AND u.role = ? AND e.evaluation_type = ? AND YEAR(e.created_at) = ?");
        $check->bind_param("iisss", $agentId, $clientId, $role, $dueType, $year);
        $check->execute();
        $duplicateExists = ($check->get_result()->num_rows > 0);
        $check->close();
        return $duplicateExists;
    }

    public function burnSecureClientToken($conn, $token) {
        $burnToken = $conn->prepare("UPDATE client_agent_mapping SET secure_token = NULL, token_expires_at = NULL WHERE secure_token = ?");
        $burnToken->bind_param("s", $token);
        $burnToken->execute();
        $success = $burnToken->affected_rows > 0;
        $burnToken->close();
        return $success;
    }

    public function submitClientAnonymousEvaluation($conn, $payload) {
        $conn->begin_transaction();
        try {
            // 1. Insert Main Evaluation Record Header
            $stmt = $conn->prepare("INSERT INTO evaluations (agent_id, evaluator_id, evaluation_type, comments, status) VALUES (?, ?, ?, ?, 'completed-Client')");
            $stmt->bind_param("iiss", $payload['agent_id'], $payload['evaluator_id'], $payload['evaluation_type'], $payload['comments_general']);
            $stmt->execute();
            $evaluationId = $conn->insert_id;
            $stmt->close();

            // 2. Loop and insert results for each submitted question
            $resStmt = $conn->prepare("INSERT INTO evaluation_results (evaluation_id, question_id, score, comment) VALUES (?, ?, ?, ?)");

            $evlr = $conn->prepare("INSERT INTO evaluation_rating (evaluation_id, score) VALUES (?, ?)");
            $evlr->bind_param("id", $evaluationId, $payload['conduct_rating']);
            $evlr->execute();

            foreach ($payload['scores'] as $questionId => $scoreValue) {
                $comment    = $payload['comments'][$questionId] ?? '';
                $questionId = (int)$questionId;
                $scoreValue = (int)$scoreValue;

                $resStmt->bind_param("iiis", $evaluationId, $questionId, $scoreValue, $comment);
                $resStmt->execute();
            }
            $resStmt->close();

            // 3. Consume token
            $burnToken = $conn->prepare("UPDATE client_agent_mapping SET secure_token = NULL, token_expires_at = NULL WHERE secure_token = ?");
            $burnToken->bind_param("s", $payload['token']);
            $burnToken->execute();
            $burnToken->close();

            // 4. Commit all transaction records cleanly
            $conn->commit();
            return true;

        } catch (Exception $e) {
            $conn->rollback();
            $this->lastError = $e->getMessage();
            return false;
        }
    }
    public function lookupSecureClientMappingWithAgent($conn, $token) {
        $lookup = $conn->prepare("
            SELECT cam.client_id, cam.agent_id, u.name AS agent_name, u.position AS agent_position
            FROM client_agent_mapping cam
            JOIN users u ON cam.agent_id = u.id
            WHERE cam.secure_token = ?
              AND (cam.token_expires_at IS NULL OR cam.token_expires_at >= NOW())
            LIMIT 1
        ");
        $lookup->bind_param("s", $token);
        $lookup->execute();
        $data = $lookup->get_result()->fetch_assoc();
        $lookup->close();
        return $data;
    }

    public function calculateEvaluationMilestoneType($conn, $agentId, $clientEvaluationPeriod = null) {
        if (!empty($clientEvaluationPeriod)) {
            $milestoneCondition = "'" . $conn->real_escape_string($clientEvaluationPeriod) . "'";
        } else {
            $milestoneCondition = "CASE
            WHEN CURRENT_DATE() <= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)
                THEN '3rd Month Probationary'
            WHEN CURRENT_DATE() <= DATE_ADD(u.date_hired, INTERVAL 5 MONTH)
                THEN '5th Month Regularization'
            ELSE
                CASE
                    WHEN (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) <= 2
                      OR (TIMESTAMPDIFF(MONTH, u.date_hired, CURRENT_DATE()) % 12) > 6
                        THEN 'Annual Review'
                    ELSE 'Mid-Year Review'
                END
            END";
        }

        $msCheck = $conn->prepare("SELECT ($milestoneCondition) AS current_due_type FROM users u WHERE u.id = ? AND CURRENT_DATE() >= DATE_SUB(DATE_ADD(u.date_hired, INTERVAL 3 MONTH), INTERVAL 14 DAY)");
        $msCheck->bind_param("i", $agentId);
        $msCheck->execute();
        $result = $msCheck->get_result()->fetch_assoc();
        $msCheck->close();

        return $result['current_due_type'] ?? 'Annual Review';
    }

    //Notification for Supervisor wher HR has completed evaluation
    /**
     * Extracts unread, actionable performance evaluation logs assigned to a Supervisor
     */
    /**
     * Extracts all evaluation notifications assigned to a Supervisor (Both Read and Unread)
     */
    public function getAllSupervisorNotifications($conn, $supervisorId) {
        $query = $conn->prepare("
            SELECT en.id, en.agent_id, en.due_type, en.evaluation_url, en.is_read, en.is_evaluated, u.name AS agent_name
            FROM evaluation_notifications en
            JOIN users u ON en.agent_id = u.id
            WHERE en.supervisor_id = ?
              AND en.is_evaluated = 0
            ORDER BY en.is_read ASC, en.created_at DESC
            LIMIT 15
        ");
        $query->bind_param("i", $supervisorId);
        $query->execute();
        $result = $query->get_result()->fetch_all(MYSQLI_ASSOC);
        $query->close();
        return $result;
    }
    /**
     * Retrieves dynamic notifications for HR role from the notifications table.
     * Maps notification parameters cleanly to fit the frontend evaluation feed dropdown.
     *
     * @param mysqli $conn
     * @param int $hrUserId
     * @return array
     */
    public function getAllHRNotifications($conn, $hrUserId) {
        $notifications = [];

        // Query notifications table specifically targeted for HR role or user ID
        $query = "
            SELECT
                n.id,
                n.user_id AS agent_id,
                n.title,
                n.message,
                COALESCE(NULLIF(TRIM(n.title), ''), 'System Notice') AS agent_name,
                COALESCE(NULLIF(TRIM(n.reference_cycle), ''), 'General Review') AS due_type,
                n.eval_year,
                n.is_read,
                n.created_at,
                CONCAT_WS(' ', u.first_name, u.last_name) AS target_agent_name
            FROM notifications n
            LEFT JOIN users u ON n.user_id = u.id
            WHERE ((n.target_role = 'HR' OR n.user_id = ?) AND notification_type ='scorecard_acknowledged' AND is_read = 0)
            ORDER BY n.created_at DESC
            LIMIT 30
        ";

        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $hrUserId);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                // Overwrite agent_name with target agent's full name if available
                if (!empty(trim($row['target_agent_name']))) {
                    $row['agent_name'] = $row['title'] . " - " . trim($row['target_agent_name']);
                }

                $notifications[] = [
                    'id'         => (int)$row['id'],
                    'agent_id'   => (int)$row['agent_id'],
                    'agent_name' => $row['agent_name'],
                    'due_type'   => $row['due_type'],
                    'is_read'    => (int)$row['is_read'],
                    'title'      => $row['title'],
                    'message'    => $row['message'],
                    'created_at' => $row['created_at']
                ];
            }
            $stmt->close();
        }

        return $notifications;
    }

    /**
     * Call this inside your existing evaluation submission pipeline (e.g., submit_evaluation.php)
     * to resolve and clean up notification alerts when a supervisor completes an assessment.
     */
    public function markNotificationAsEvaluated($conn, $supervisorId, $agentId, $dueType, $year) {
        $stmt = $conn->prepare("
            UPDATE evaluation_notifications
            SET is_read = 1, is_evaluated = 1
            WHERE supervisor_id = ? AND agent_id = ? AND due_type = ? AND evaluation_year = ?
        ");
        $stmt->bind_param("iisi", $supervisorId, $agentId, $dueType, $year);
        $stmt->execute();
        $stmt->close();
    }

    public function getBaseUrl() {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
        $host = $_SERVER['HTTP_HOST'];
        $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

        return $protocol . $host . $scriptDir;
    }

    /**
     * Calculates weighted performance scores and tenure for multi-client agents.
     *
     * @param mysqli $conn
     * @param int $agentId
     * @param string $evaluationPeriod
     * @param int $year
     * @return array
     */
    public function calculateMultiClientAgentScore($conn, $agentId, $evaluationPeriod, $year) {
        $queryMappings = "
            SELECT
                cam.client_id,
                u.name AS client_name,
                cam.assigned_hours,
                cam.client_start_date
            FROM client_agent_mapping cam
            JOIN users u ON cam.client_id = u.id
            WHERE cam.agent_id = ?
        ";

        $stmt = $conn->prepare($queryMappings);
        $stmt->bind_param("i", $agentId);
        $stmt->execute();
        $assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($assignments)) {
            return ['total_weighted_score' => 0, 'breakdown' => []];
        }

        $totalShiftHours = 0;
        foreach ($assignments as $a) {
            $totalShiftHours += (float)$a['assigned_hours'];
        }

        if ($totalShiftHours <= 0) $totalShiftHours = 8.00;

        $breakdown = [];
        $totalWeightedScore = 0;

        foreach ($assignments as $assignment) {
            $clientId   = $assignment['client_id'];
            $hours      = (float)$assignment['assigned_hours'];
            $startDate  = $assignment['client_start_date'];

            // Compute Client Tenure in Days / Months
            $startDateObj = new DateTime($startDate);
            $nowObj       = new DateTime();
            $tenureDays   = $startDateObj->diff($nowObj)->days;
            $tenureMonths = round($tenureDays / 30.44, 1);

            // Scenario Weight Mapping (For 8-hour total split)
            if ($totalShiftHours == 8.00) {
                switch ((int)$hours) {
                    case 1: $weightPct = 20.0; break;
                    case 2: $weightPct = 30.0; break;
                    case 3: $weightPct = 40.0; break;
                    case 4: $weightPct = 50.0; break;
                    case 5: $weightPct = 60.0; break;
                    case 6: $weightPct = 70.0; break;
                    case 7: $weightPct = 80.0; break;
                    default: $weightPct = ($hours / $totalShiftHours) * 100; break;
                }
            } else {
                $weightPct = ($hours / $totalShiftHours) * 100;
            }

            // Fetch Raw Score from Client Evaluation
            $scoreQuery = "
                SELECT overall_score
                FROM evaluations
                WHERE agent_id = ? AND client_id = ? AND due_type = ? AND eval_year = ?
                LIMIT 1
            ";
            $stmtScore = $conn->prepare($scoreQuery);
            $stmtScore->bind_param("iisi", $agentId, $clientId, $evaluationPeriod, $year);
            $stmtScore->execute();
            $scoreResult = $stmtScore->get_result()->fetch_assoc();
            $stmtScore->close();

            $clientScore = $scoreResult ? (float)$scoreResult['overall_score'] : 0.00;
            $weightedContribution = ($clientScore * ($weightPct / 100));

            $totalWeightedScore += $weightedContribution;

            $breakdown[] = [
                'client_id'             => $clientId,
                'client_name'           => $assignment['client_name'],
                'client_start_date'     => date('M d, Y', strtotime($startDate)),
                'client_tenure_months'  => $tenureMonths,
                'assigned_hours'        => $hours,
                'weight_percentage'     => $weightPct,
                'raw_client_score'      => $clientScore,
                'weighted_contribution' => round($weightedContribution, 2)
            ];
        }

        return [
            'agent_id'             => $agentId,
            'total_shift_hours'    => $totalShiftHours,
            'total_weighted_score' => round($totalWeightedScore, 2),
            'breakdown'            => $breakdown
        ];
    }

    /**
     * Assigns an agent to a client with extended tenure and rating weight parameters.
     *
     * @param mysqli $conn MySQLi connection instance
     * @param int $clientId
     * @param int $agentId
     * @param float $assignedHours
     * @param string $startDate Format: YYYY-MM-DD
     * @param float $weightPct
     * @return bool
     */
    public function assignAgentExtended($conn, $clientId, $agentId, $assignedHours, $startDate, $weightPct)
    {
        $stmt = $conn->prepare("INSERT INTO client_agent_mapping (client_id, agent_id, assigned_hours, client_start_date, weight_percentage) VALUES (?, ?, ?, ?, ?)");

        // "iidsd" types:
        // i = integer (client_id)
        // i = integer (agent_id)
        // d = double/float (assigned_hours)
        // s = string (client_start_date)
        // d = double/float (weight_percentage)
        $stmt->bind_param("iidsd", $clientId, $agentId, $assignedHours, $startDate, $weightPct);

        return $stmt->execute();
    }

    public function updateAgentRole($conn, $agentId, $newRole)
    {
        $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
        $stmt->bind_param("si", $newRole, $agentId);
        return $stmt->execute();
    }

    public function agentCurrentRole($conn, $agentId)
    {
        $stmt = $conn->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $agentId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        return $result['role'] ?? null;
    }
}
