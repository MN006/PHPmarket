<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/connect.php';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$orderActionMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_order_status') {
    $token = $_POST['csrf_token'] ?? '';
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $status = $_POST['status'] ?? '';
    $allowedStatuses = ['pending', 'processing', 'completed', 'cancelled', 'refunded'];

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $orderActionMessage = 'Your form expired. Reload and try again.';
    } elseif ($orderId < 1 || !in_array($status, $allowedStatuses, true)) {
        $orderActionMessage = 'Choose a valid order status.';
    } else {
        try {
            $updateStmt = mysqli_prepare($conn, 'UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            mysqli_stmt_bind_param($updateStmt, 'si', $status, $orderId);
            mysqli_stmt_execute($updateStmt);
            $foundOrder = mysqli_stmt_affected_rows($updateStmt) > 0;
            mysqli_stmt_close($updateStmt);

            if (!$foundOrder) {
                $checkStmt = mysqli_prepare($conn, 'SELECT id FROM orders WHERE id = ?');
                mysqli_stmt_bind_param($checkStmt, 'i', $orderId);
                mysqli_stmt_execute($checkStmt);
                $foundOrder = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt)) !== null;
                mysqli_stmt_close($checkStmt);
            }

            if (!$foundOrder) {
                $orderActionMessage = 'Order not found.';
            } else {
                header('Location: admin.php?status_updated=1');
                exit;
            }
        } catch (Throwable $exception) {
            $orderActionMessage = 'Could not update the order status.';
        }
    }
}

$summarySql = "SELECT
    (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'completed' AND currency = 'USD') AS gross_sales_usd,
    (SELECT COUNT(*) FROM orders) AS order_count,
    (SELECT COUNT(*) FROM games WHERE is_published = 1 AND deleted_at IS NULL) AS catalog_games,
    (SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_active = 1 AND deleted_at IS NULL) AS customers";
$summaryResult = mysqli_query($conn, $summarySql);
if (!$summaryResult) {
    http_response_code(500);
    exit('Could not load admin summary.');
}
$summary = mysqli_fetch_assoc($summaryResult);

$ordersSql = "SELECT
    o.id,
    o.order_number,
    o.status,
    o.total_amount,
    o.currency,
    o.created_at,
    COALESCE(NULLIF(u.full_name, ''), u.email, 'Customer') AS customer_name,
    GROUP_CONCAT(DISTINCT oi.game_title ORDER BY oi.id SEPARATOR ', ') AS products
FROM orders AS o
LEFT JOIN users AS u ON u.id = o.user_id
LEFT JOIN order_items AS oi ON oi.order_id = o.id
GROUP BY o.id, o.order_number, o.status, o.total_amount, o.currency, o.created_at, u.full_name, u.email
ORDER BY o.created_at DESC
LIMIT 10";
$ordersResult = mysqli_query($conn, $ordersSql);
if (!$ordersResult) {
    http_response_code(500);
    exit('Could not load recent orders.');
}
$orders = mysqli_fetch_all($ordersResult, MYSQLI_ASSOC);
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>Admin overview — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
</head>

<body class="min-h-screen bg-[#0b0d12] text-slate-100 antialiased">
    <header class="border-b border-white/[0.07] bg-[#0b0d12]/95">
        <nav aria-label="Admin navigation"
            class="mx-auto flex h-[72px] max-w-[1440px] items-center justify-between px-4 sm:px-7 lg:px-10">
            <a href="dashboard.php" class="flex items-center gap-3" aria-label="Playforge home">
                <span
                    class="grid h-10 w-10 place-items-center rounded-xl bg-violet-500 text-white shadow-lg shadow-violet-950/40">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-6 w-6">
                        <path
                            d="M8.2 8.5h7.6a4.8 4.8 0 0 1 4.6 3.5l.8 2.9a2.1 2.1 0 0 1-3.4 2.1l-2.3-1.9H8.5l-2.3 1.9a2.1 2.1 0 0 1-3.4-2.1l.8-2.9a4.8 4.8 0 0 1 4.6-3.5Z"
                            stroke="currentColor" stroke-width="1.7" />
                        <path d="M8 11v4m-2-2h4m5.5-.6h.01m2.5 1.8h.01" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" />
                    </svg>
                </span>
                <span class="text-lg font-bold tracking-tight">playforge<span class="text-violet-400">.</span></span>
            </a>
            <div class="flex items-center gap-3">
                <span
                    class="hidden rounded-full border border-violet-300/15 bg-violet-300/10 px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.15em] text-violet-200 sm:inline-flex">Admin
                    workspace</span>
                <a href="dashboard.php"
                    class="rounded-lg border border-white/10 px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-violet-400/40 hover:text-white">View
                    storefront <span aria-hidden="true">↗</span></a>
                <a href="admin-users.php"
                    class="rounded-lg border border-white/10 px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-violet-400/40 hover:text-white">Manage users</a>
                <a href="profile.php"
                    class="rounded-lg border border-white/10 px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-violet-400/40 hover:text-white">Profile</a>
                <a href="logout.php"
                    class="rounded-lg border border-white/10 px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-violet-400/40 hover:text-white">Log out</a>
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-[#25203a] text-xs font-bold text-violet-200"
                    aria-label="Signed in as admin">AD</span>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-[1440px] px-4 pb-14 pt-8 sm:px-7 sm:pt-10 lg:px-10">
        <section class="mb-8 flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Store management</p>
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">Admin overview<span
                        class="text-violet-400">.</span></h1>
                <p class="mt-2 text-sm text-slate-400">A snapshot of your storefront and catalog.</p>
            </div>
            <p class="text-xs text-slate-500">Live data from your store</p>
        </section>

        <?php if (!empty($_GET['status_updated'])): ?>
        <div data-auto-dismiss="5000" role="status" aria-live="polite" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 shadow-lg shadow-emerald-950/10">
            <span>Order status updated.</span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-emerald-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php elseif ($orderActionMessage !== ''): ?>
        <div data-auto-dismiss="9000" role="alert" aria-live="assertive" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 shadow-lg shadow-rose-950/10">
            <span><?= htmlspecialchars($orderActionMessage, ENT_QUOTES, 'UTF-8') ?></span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-rose-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php endif; ?>

        <section aria-label="Store summary" class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Gross sales</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-violet-500/10 text-violet-300"
                        aria-hidden="true">＄</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight">$<?= number_format((float) ($summary['gross_sales_usd'] ?? 0), 2) ?></p>
                <p class="mt-1 text-xs text-slate-500">Completed orders in USD</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Orders</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-sky-400/10 text-sky-300"
                        aria-hidden="true">▤</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= number_format((int) ($summary['order_count'] ?? 0)) ?></p>
                <p class="mt-1 text-xs text-slate-500">All order statuses</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Catalog games</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-amber-400/10 text-amber-300"
                        aria-hidden="true">✦</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= number_format((int) ($summary['catalog_games'] ?? 0)) ?></p>
                <p class="mt-1 text-xs text-slate-500">Published games</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Customers</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-rose-400/10 text-rose-300"
                        aria-hidden="true">♙</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= number_format((int) ($summary['customers'] ?? 0)) ?></p>
                <p class="mt-1 text-xs text-slate-500">Active customer accounts</p>
            </article>
        </section>

        <section aria-labelledby="orders-heading"
            class="overflow-hidden rounded-2xl border border-white/[0.07] bg-[#11141b]">
            <div
                class="flex flex-col gap-4 border-b border-white/[0.07] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 id="orders-heading" class="text-lg font-semibold tracking-tight">Recent orders</h2>
                    <p class="mt-1 text-xs text-slate-500">The latest orders from your storefront</p>
                </div>
                <label
                    class="flex h-10 items-center gap-2 rounded-lg border border-white/[0.09] bg-[#0b0d12] px-3 text-slate-500 focus-within:border-violet-400/60">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-4 w-4">
                        <circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.7" />
                        <path d="m16 16 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                    </svg>
                    <span class="sr-only">Filter orders</span><input id="order-search" type="search"
                        placeholder="Filter orders…"
                        class="w-40 bg-transparent text-xs text-white outline-none placeholder:text-slate-500">
                </label>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-white/[0.02] text-[10px] uppercase tracking-[0.14em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-semibold">Order</th>
                            <th class="px-6 py-3 font-semibold">Customer</th>
                            <th class="px-6 py-3 font-semibold">Product</th>
                            <th class="px-6 py-3 font-semibold">Date</th>
                            <th class="px-6 py-3 font-semibold">Status</th>
                            <th class="px-6 py-3 font-semibold">Update status</th>
                            <th class="px-6 py-3 text-right font-semibold">Total</th>
                        </tr>
                    </thead>
                    <tbody id="orders-table" class="divide-y divide-white/[0.06]">
                        <?php foreach ($orders as $order): ?>
                        <?php
                        $orderNumber = $order['order_number'] ?: 'PF-' . str_pad((string) $order['id'], 4, '0', STR_PAD_LEFT);
                        $statusClass = match ($order['status']) {
                            'completed' => 'bg-emerald-400/10 text-emerald-300',
                            'processing' => 'bg-amber-400/10 text-amber-200',
                            'refunded', 'cancelled' => 'bg-rose-400/10 text-rose-300',
                            default => 'bg-slate-400/10 text-slate-300',
                        };
                        ?>
                        <tr class="order-row">
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#<?= htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-4 text-slate-300"><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="max-w-[280px] truncate px-6 py-4 text-slate-400"><?= htmlspecialchars($order['products'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500"><?= htmlspecialchars(date('M j, Y', strtotime($order['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-4"><span class="rounded-full px-2.5 py-1 text-[10px] font-semibold <?= $statusClass ?>"><?= htmlspecialchars(ucfirst($order['status']), ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td class="px-6 py-4">
                                <form method="POST" action="admin.php" class="flex items-center gap-2">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="update_order_status">
                                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                    <select name="status" class="rounded-md border border-white/10 bg-[#0b0d12] px-2 py-1.5 text-xs text-white">
                                        <?php foreach (['pending', 'processing', 'completed', 'cancelled', 'refunded'] as $statusOption): ?>
                                        <option value="<?= $statusOption ?>" <?= $order['status'] === $statusOption ? 'selected' : '' ?>><?= ucfirst($statusOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="text-xs font-medium text-violet-300 transition hover:text-violet-200">Save</button>
                                </form>
                            </td>
                            <td class="whitespace-nowrap px-6 py-4 text-right font-medium"><?= htmlspecialchars($order['currency'], ENT_QUOTES, 'UTF-8') ?> <?= number_format((float) $order['total_amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$orders): ?>
                        <tr><td colspan="7" class="px-6 py-10 text-center text-sm text-slate-500">No orders yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <p id="empty-state" class="hidden px-6 py-10 text-center text-sm text-slate-500">No orders match
                    that filter.</p>
            </div>
            <div
                class="flex items-center justify-between border-t border-white/[0.07] px-6 py-4 text-xs text-slate-500">
                <span>Showing <?= count($orders) ?> recent order<?= count($orders) === 1 ? '' : 's' ?></span><button type="button" id="reset-filter"
                    class="font-medium text-violet-300 transition hover:text-violet-200">Reset filter</button>
            </div>
        </section>
        <p class="mt-5 text-center text-[11px] text-slate-600">Sales summary includes completed USD orders. Checkout currently creates pending orders; no payment is collected.</p>
    </main>
    <script>
    const search = document.querySelector('#order-search');
    const rows = [...document.querySelectorAll('.order-row')];
    const emptyState = document.querySelector('#empty-state');

    function filterOrders() {
        const query = search.value.trim().toLowerCase();
        let visible = 0;
        rows.forEach((row) => {
            const matches = row.textContent.toLowerCase().includes(query);
            row.hidden = !matches;
            if (matches) visible++;
        });
        emptyState.classList.toggle('hidden', visible !== 0);
    }
    search.addEventListener('input', filterOrders);
    document.querySelector('#reset-filter').addEventListener('click', () => {
        search.value = '';
        filterOrders();
        search.focus();
    });
    </script>
    <script src="js/auto-dismiss.js" defer></script>
</body>

</html>
