<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../views/auth/login.php");
    exit();
}
if ($_SESSION['role'] !== 'Administrator') {
    echo "Access Denied. You do not have permission to access this page.";
    exit();
}
?>

<?php include_once('../partials/header.php'); ?>

<?php
    require_once '../../models/Database.php';
    require_once '../../models/Report.php';

    // Month picker (YYYY-MM). Anything invalid falls back to the current month.
    $month = $_GET['month'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        $month = date('Y-m');
    }
    $start = $month . '-01 00:00:00';
    $end   = (new DateTime($start))->modify('+1 month')->format('Y-m-d H:i:s');

    $report     = new Report();
    $created    = $report->countCreated($start, $end);
    $completed  = $report->countCompleted($start, $end);
    $unresolved = $report->countUnresolved();
    $unassigned   = $report->countUnassigned($start, $end);

    // One small card with a table, used for each breakdown
    function breakdownCard($title, $rows) {
        echo '<div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">';
        echo '<h6 class="fw-bold mb-3">' . htmlspecialchars($title) . '</h6>';
        if (empty($rows)) {
            echo '<p class="text-muted mb-0">No tickets.</p>';
        } else {
            echo '<table class="table table-sm mb-0"><tbody>';
            foreach ($rows as $r) {
                echo '<tr><td>' . htmlspecialchars($r['label']) . '</td>';
                echo '<td class="text-end fw-bold">' . (int) $r['total'] . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div></div></div>';
    }
?>

    <main class="p-4 p-md-4 flex-grow-1">

        <!-- Page Header & Month Filter -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="fw-bolder mb-1 text-dark fs-3">Monthly Summary Report</h2>
                <p class="text-muted mb-0 fw-medium">Summary for <?= htmlspecialchars(date('F Y', strtotime($start))) ?></p>
            </div>
            <form method="GET" class="d-flex gap-2">
                <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($month) ?>">
                <button type="submit" class="btn btn-success fw-bold px-4">Show</button>
                <button type="button" class="btn btn-default fw-bold" style="border: 1px solid #8888" onclick="window.print();">Print</button>
            </form>
        </div>

        <!-- Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm rounded-4"><div class="card-body">
                <div class="text-muted fw-semibold">Tickets Created</div>
                <div class="fs-1 fw-bold"><?= $created ?></div></div></div></div>
            <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm rounded-4"><div class="card-body">
                <div class="text-muted fw-semibold">Tickets Completed</div>
                <div class="fs-1 fw-bold text-success"><?= $completed ?></div></div></div></div>
            <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm rounded-4"><div class="card-body">
                <div class="text-muted fw-semibold">Unresolved Now</div>
                <div class="fs-1 fw-bold"><?= $unresolved ?></div></div></div></div>
            <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm rounded-4"><div class="card-body">
                <div class="text-muted fw-semibold">Unassigned</div>
                <div class="fs-1 fw-bold text-warning"><?= $unassigned === null ? '-' : $unassigned ?></div></div></div></div>
        </div>

        <!-- Breakdowns of tickets created in the selected month -->
        <h5 class="fw-bold mb-3">Tickets created in <?= htmlspecialchars(date('F Y', strtotime($start))) ?></h5>
        <div class="row g-3">
            <?php
                breakdownCard('By Category', $report->createdByCategory($start, $end));
                breakdownCard('By Priority', $report->createdByPriority($start, $end));
                breakdownCard('By Current Status', $report->createdByStatus($start, $end));
                breakdownCard('By Assigned Agent', $report->createdByAgent($start, $end));
            ?>
        </div>
    </main>

    <script>
        // Set Breadcrumb
        document.getElementById("breadcrumb_title").innerHTML = "Monthly Summary Report";
        document.getElementById("breadcrumb_item_1").querySelector('a').innerHTML = "Reports";
        document.getElementById("breadcrumb_item_2").innerHTML = "Monthly Summary Report";

        //Activate Sidebar Link
        document.getElementById("sb_reports").classList.add("sidebar-active");
    </script>

<?php include('../partials/footer.php'); ?>
