<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
check_auth('admin');

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$username_filter = isset($_GET['username']) && is_string($_GET['username']) ? trim($_GET['username']) : '';
$module_filter = isset($_GET['module']) && is_string($_GET['module']) ? trim($_GET['module']) : '';
$start_date = isset($_GET['start_date']) && is_string($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) && is_string($_GET['end_date']) ? trim($_GET['end_date']) : '';

function activity_filter_date($value) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
        return '';
    }
    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
}

$start_date = activity_filter_date($start_date);
$end_date = activity_filter_date($end_date);

$user_options = [];
$user_result = mysqli_query($db, "SELECT DISTINCT username FROM activity_log WHERE username IS NOT NULL AND username <> '' ORDER BY username ASC");
while ($user_result && ($option = mysqli_fetch_assoc($user_result))) {
    $user_options[] = $option['username'];
}

$module_options = [];
$module_result = mysqli_query($db, "SELECT DISTINCT module FROM activity_log WHERE module IS NOT NULL AND module <> '' ORDER BY module ASC");
while ($module_result && ($option = mysqli_fetch_assoc($module_result))) {
    $module_options[] = $option['module'];
}

$conditions = [];
if ($search !== '') {
    $value = mysqli_real_escape_string($db, $search);
    $conditions[] = "(username LIKE '%$value%' OR action LIKE '%$value%' OR module LIKE '%$value%' OR CAST(id AS CHAR) LIKE '%$value%')";
}
if ($username_filter !== '') {
    $value = mysqli_real_escape_string($db, $username_filter);
    $conditions[] = "username = '$value'";
}
if ($module_filter !== '') {
    $value = mysqli_real_escape_string($db, $module_filter);
    $conditions[] = "module = '$value'";
}
if ($start_date !== '') {
    $conditions[] = "activity_date >= '$start_date 00:00:00'";
}
if ($end_date !== '') {
    $conditions[] = "activity_date < DATE_ADD('$end_date', INTERVAL 1 DAY)";
}

$where_sql = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$data = mysqli_query($db, "SELECT * FROM activity_log$where_sql ORDER BY id DESC");
$result_count = $data ? mysqli_num_rows($data) : 0;
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Activity | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        .activity-filters {
            display: grid;
            grid-template-columns: minmax(220px, 2fr) repeat(4, minmax(140px, 1fr)) auto;
            gap: 14px;
            align-items: end;
        }
        .activity-filter-field label {
            display: block;
            margin-bottom: 6px;
            color: var(--text-secondary);
            font-size: 12px;
            font-weight: 600;
        }
        .activity-filter-field input,
        .activity-filter-field select {
            width: 100%;
            min-height: 38px;
            padding: 8px 11px;
            border: 1px solid var(--border-dark);
            border-radius: 7px;
            background: rgba(0, 0, 0, .03);
            color: var(--text-main);
            font: inherit;
            box-sizing: border-box;
        }
        .activity-filter-field input:focus,
        .activity-filter-field select:focus {
            border-color: var(--accent-color);
            outline: none;
        }
        .activity-filter-actions {
            display: flex;
            gap: 8px;
        }
        .activity-result-count {
            margin: 0 0 12px;
            color: var(--text-secondary);
            font-size: 12px;
            font-weight: 600;
        }
        @media (max-width: 1200px) {
            .activity-filters {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }
        @media (max-width: 720px) {
            .activity-filters {
                grid-template-columns: 1fr;
            }
            .activity-filter-actions .btn {
                flex: 1;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="dashboard-title-row">
        <h1>Admin Activity Log</h1>
    </div>

    <div class="card" style="margin-bottom: 20px; padding: 20px;">
        <form method="get" class="activity-filters">
            <div class="activity-filter-field">
                <label for="activitySearch">Search</label>
                <input type="text" class="search" id="activitySearch" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="User, action, module or ID">
            </div>
            <div class="activity-filter-field">
                <label for="activityUsername">User</label>
                <select id="activityUsername" name="username">
                    <option value="">All users</option>
                    <?php foreach ($user_options as $username): ?>
                        <option value="<?php echo htmlspecialchars($username); ?>" <?php echo $username_filter === $username ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($username); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="activity-filter-field">
                <label for="activityModule">Module</label>
                <select id="activityModule" name="module">
                    <option value="">All modules</option>
                    <?php foreach ($module_options as $module): ?>
                        <option value="<?php echo htmlspecialchars($module); ?>" <?php echo $module_filter === $module ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($module); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="activity-filter-field">
                <label for="activityStartDate">From date</label>
                <input type="date" id="activityStartDate" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
            </div>
            <div class="activity-filter-field">
                <label for="activityEndDate">To date</label>
                <input type="date" id="activityEndDate" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
            </div>
            <div class="activity-filter-actions">
                <button type="submit" class="btn">Apply</button>
                <a href="activity.php" class="btn btn-secondary">Clear</a>
            </div>
        </form>
    </div>

    <p class="activity-result-count">
        <?php echo $result_count === 1 ? '1 activity record' : number_format($result_count) . ' activity records'; ?>
    </p>

    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Module</th>
                    <th>Date</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($data) > 0): ?>
                    <?php while ($row = mysqli_fetch_assoc($data)): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row["id"]); ?></td>
                        <td style="font-weight: 600;"><?php echo htmlspecialchars($row["username"]); ?></td>
                        <td>
                            <span class="badge booked" style="font-size: 11px;">
                                <?php echo htmlspecialchars($row["action"]); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($row["module"]); ?></td>
                        <td style="color: var(--text-secondary);"><?php echo htmlspecialchars($row["activity_date"]); ?></td>
                        <td>
                            <a href="activity_view.php?id=<?php echo $row['id']; ?>" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px; border-radius: 8px;">View</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--text-secondary); padding: 40px 0;">
                            No activity records found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
