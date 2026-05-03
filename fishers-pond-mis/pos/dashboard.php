<?php
// Prevent browser caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

session_start();
require __DIR__ . '/../config.php';

$isAdmin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$isSuperAdmin = $isAdmin && ($_SESSION['admin_role'] ?? 'Admin') === 'SuperAdmin';
$isManager = isset($_SESSION['position_id']) && $_SESSION['position_id'] == 1;

if (!$isAdmin && !$isManager) {
    if (isset($_SESSION['position_id']) && $_SESSION['position_id'] == 3) {
        header("Location: index.php"); // Cashiers go back to POS
    } else {
        header("Location: ../employees/index.php");
    }
    exit;
}

// Queries logic with dropdown filter
$filter = $_GET['filter'] ?? 'Today';
$today = date('Y-m-d');
$startDate = $today;
$endDate = $today;

if ($filter === 'Weekly') {
    $startDate = date('Y-m-d', strtotime('-7 days'));
} elseif ($filter === 'Monthly') {
    $startDate = date('Y-m-01');
} elseif ($filter === 'Bi-Monthly') {
    $startDate = date('Y-m-d', strtotime('-2 months'));
} elseif ($filter === 'Annual') {
    $startDate = date('Y-m-d', strtotime('-1 year'));
}

$revTotalStmt = $pdo->prepare("SELECT SUM(GrandTotal) FROM orders WHERE DATE(OrderDate) >= ? AND DATE(OrderDate) <= ? AND Status != 'Voided'");
$revTotalStmt->execute([$startDate, $endDate]);
$revTotal = $revTotalStmt->fetchColumn() ?: 0;

$ordersTotalStmt = $pdo->prepare("SELECT COUNT(OrderID) FROM orders WHERE DATE(OrderDate) >= ? AND DATE(OrderDate) <= ? AND Status != 'Voided'");
$ordersTotalStmt->execute([$startDate, $endDate]);
$totalOrders = $ordersTotalStmt->fetchColumn() ?: 0;

$recentOrdersStmt = $pdo->prepare("
    SELECT o.OrderID, o.GrandTotal, o.OrderDate, e.FirstName, o.Status 
    FROM orders o 
    LEFT JOIN employee e ON o.StaffID = e.staffID 
    WHERE DATE(o.OrderDate) >= ? AND DATE(o.OrderDate) <= ?
    ORDER BY o.OrderID DESC LIMIT 15
");
$recentOrdersStmt->execute([$startDate, $endDate]);
$recentOrders = $recentOrdersStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Fisher's Pond</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>
<body>
    <div class="page-wrapper">
        <!-- Sidebar -->
        <?php include 'sidebar.php'; ?>

        <main class="page-content">
            <div class="flex-row-center" style="justify-content: space-between; margin-bottom: 24px;">
                <h1 style="margin: 0;">Analytics Dashboard</h1>
                <form method="GET" class="flex-row-center">
                    <label class="text-bold">View: </label>
                    <select name="filter" class="form-input form-input-nomargin" style="width: 200px;" onchange="this.form.submit()">
                        <option value="Today" <?= $filter === 'Today' ? 'selected' : '' ?>>Today</option>
                        <option value="Weekly" <?= $filter === 'Weekly' ? 'selected' : '' ?>>Weekly</option>
                        <option value="Monthly" <?= $filter === 'Monthly' ? 'selected' : '' ?>>Month-to-Date</option>
                        <option value="Bi-Monthly" <?= $filter === 'Bi-Monthly' ? 'selected' : '' ?>>Bi-Monthly</option>
                        <option value="Annual" <?= $filter === 'Annual' ? 'selected' : '' ?>>Annual</option>
                    </select>
                </form>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card primary">
                    <h3>Orders (<?= htmlspecialchars($filter) ?>)</h3>
                    <div class="value"><?= number_format($totalOrders) ?></div>
                </div>
                <div class="stat-card success">
                    <h3>Revenue (<?= htmlspecialchars($filter) ?>)</h3>
                    <div class="value">₱<?= number_format($revTotal, 2) ?></div>
                </div>
            </div>

            <div class="table-container">
                <h2>Recent Transactions</h2>
                <?php if (empty($recentOrders)): ?>
                    <p class="text-muted">No recent orders found.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Date & Time</th>
                                <th>Cashier</th>
                                <th>Total Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td class="text-bold">#<?= str_pad($order['OrderID'], 5, '0', STR_PAD_LEFT) ?></td>
                                <td class="text-muted"><?= date('M j, Y h:i A', strtotime($order['OrderDate'])) ?></td>
                                <td><?= htmlspecialchars($order['FirstName'] ?? 'Admin') ?></td>
                                <td class="item-total-bold">₱<?= number_format($order['GrandTotal'], 2) ?></td>
                                <td><span class="status-badge status-<?= htmlspecialchars($order['Status']) ?>"><?= htmlspecialchars($order['Status']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Quick Clock Modal -->
    <div id="quickClockModal" class="modal-overlay hidden">
        <div class="modal">
            <button class="modal-close" id="btnCloseModal">&times;</button>
            <h3>Quick Clock In / Out</h3>
            <p class="text-muted-sm mb-20">Enter your Staff ID and Password.</p>
            <div id="quickClockRes" class="quick-clock-res hidden"></div>
            
            <form id="frmQuickClock">
                <input type="text" id="qc_login_id" placeholder="Staff ID or Username" required class="form-input">
                <input type="password" id="qc_password" placeholder="Password" required class="form-input">
                
                <div class="flex-row-gap mt-20">
                    <button type="button" class="btn btn-clock-in flex-1" onclick="submitQuickClock('in')">Clock In</button>
                    <button type="button" class="btn btn-clock-out flex-1" onclick="submitQuickClock('out')">Clock Out</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Toast Notification System included from index -->
    <script>
        function showToast(message, type = 'default') {
            const container = document.getElementById('toastContainer') || (() => {
                const div = document.createElement('div');
                div.id = 'toastContainer'; div.className = 'toast-container';
                document.body.appendChild(div); return div;
            })();
            const toast = document.createElement('div');
            toast.className = `toast toast-${type}`; toast.innerText = message;
            toast.style.cursor = 'pointer';
            toast.addEventListener('click', () => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 200); });
            container.appendChild(toast);
            setTimeout(() => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 300); }, 3000);
        }

        const modal = document.getElementById('quickClockModal');
        const btnOpen = document.getElementById('btnQuickClock');
        const btnClose = document.getElementById('btnCloseModal');

        if (btnOpen) {
            btnOpen.addEventListener('click', () => {
                modal.classList.remove('hidden');
                modal.classList.add('show-flex');
                document.getElementById('qc_login_id').focus();
            });
        }
        if (btnClose) {
            btnClose.addEventListener('click', () => {
                modal.classList.add('hidden');
                modal.classList.remove('show-flex');
                document.getElementById('quickClockRes').classList.add('hidden');
                document.getElementById('quickClockRes').classList.remove('show-block');
                document.getElementById('frmQuickClock').reset();
            });
        }

        async function submitQuickClock(actionType) {
            const login_id = document.getElementById('qc_login_id').value;
            const password = document.getElementById('qc_password').value;
            const resDiv = document.getElementById('quickClockRes');

            if (!login_id || !password) {
                resDiv.classList.remove('hidden');
                resDiv.classList.add('show-block');
                resDiv.className = 'quick-clock-res alert-box alert-error show-block';
                resDiv.innerText = 'Please enter both ID and Password.';
                return;
            }

            try {
                const fd = new FormData();
                fd.append('login_id', login_id);
                fd.append('password', password);
                fd.append('clock_action', actionType);

                const response = await fetch('ajax_clock.php', { method: 'POST', body: fd });
                const data = await response.json();

                resDiv.classList.remove('hidden');
                resDiv.classList.add('show-block');
                if (data.ok) {
                    resDiv.className = 'quick-clock-res alert-box alert-success show-block';
                    resDiv.innerText = data.msg;
                    setTimeout(() => {
                        if (btnClose) btnClose.click();
                        if (actionType === 'out' && data.is_self) {
                            window.location.href = '../index.php';
                        }
                    }, 2500);
                } else {
                    resDiv.className = 'quick-clock-res alert-box alert-error show-block';
                    resDiv.innerText = data.msg;
                }
            } catch (err) {
                resDiv.classList.remove('hidden');
                resDiv.classList.add('show-block');
                resDiv.className = 'quick-clock-res alert-box alert-error show-block';
                resDiv.innerText = 'Network Error. Please try again.';
            }
        }
    </script>
</body>
</html>
