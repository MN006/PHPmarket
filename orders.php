<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}

require_once __DIR__ . '/connect.php';
$userId = (int) $_SESSION['id'];

$ordersSql = "SELECT
    o.id,
    o.order_number,
    o.status,
    o.total_amount,
    o.currency,
    o.created_at,
    GROUP_CONCAT(CONCAT(oi.game_title, ' × ', oi.quantity) ORDER BY oi.id SEPARATOR ', ') AS products
FROM orders AS o
LEFT JOIN order_items AS oi ON oi.order_id = o.id
WHERE o.user_id = ?
GROUP BY o.id, o.order_number, o.status, o.total_amount, o.currency, o.created_at
ORDER BY o.created_at DESC";
$ordersStmt = mysqli_prepare($conn, $ordersSql);
mysqli_stmt_bind_param($ordersStmt, 'i', $userId);
mysqli_stmt_execute($ordersStmt);
$ordersResult = mysqli_stmt_get_result($ordersStmt);
$orders = mysqli_fetch_all($ordersResult, MYSQLI_ASSOC);
mysqli_stmt_close($ordersStmt);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>My orders — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
</head>

<body class="min-h-screen bg-[#0b0d12] text-slate-100 antialiased">
    <header class="border-b border-white/[0.07] bg-[#0b0d12]/95">
        <nav class="mx-auto flex h-[72px] max-w-[1440px] items-center justify-between px-4 sm:px-7 lg:px-10">
            <a href="dashboard.php" class="flex items-center gap-3" aria-label="Playforge home">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-500 text-white shadow-lg shadow-violet-950/40" aria-hidden="true">P</span>
                <span class="text-lg font-bold tracking-tight">playforge<span class="text-violet-400">.</span></span>
            </a>
            <div class="flex items-center gap-5">
                <a href="cart.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Cart</a>
                <a href="profile.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Profile</a>
                <a href="dashboard.php" class="text-xs font-medium text-slate-400 transition hover:text-white">Storefront</a>
                <a href="logout.php" class="text-xs font-medium text-slate-400 transition hover:text-white">Log out</a>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-6xl px-4 pb-14 pt-8 sm:px-7 sm:pt-10">
        <section class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Account</p>
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">My orders<span class="text-violet-400">.</span></h1>
            <p class="mt-2 text-sm text-slate-400">Review orders placed with your account.</p>
            </div>
            <div class="rounded-xl border border-white/[0.07] bg-[#11141b] px-4 py-3">
                <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Orders placed</p>
                <p class="mt-1 text-lg font-semibold text-white"><?= count($orders) ?></p>
            </div>
        </section>

        <?php if (!empty($_GET['placed'])): ?>
        <div data-auto-dismiss="7000" role="status" aria-live="polite" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 shadow-lg shadow-emerald-950/10">
            <span>Order <?= htmlspecialchars((string) $_GET['placed'], ENT_QUOTES, 'UTF-8') ?> was placed and is pending review. No payment was collected.</span>
            <button type="button" data-dismiss aria-label="Dismiss notification" class="shrink-0 rounded-md px-2 py-1 text-emerald-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php endif; ?>

        <section class="overflow-hidden rounded-2xl border border-white/[0.07] bg-[#11141b]">
            <?php if (!$orders): ?>
            <div class="px-6 py-16 text-center">
                <p class="text-sm font-medium text-slate-200">You haven’t placed any orders yet.</p>
                <a href="dashboard.php" class="mt-4 inline-block text-sm font-medium text-violet-300 transition hover:text-violet-200">Browse games</a>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-white/[0.02] text-[10px] uppercase tracking-[0.14em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-semibold">Order</th>
                            <th class="px-6 py-3 font-semibold">Games</th>
                            <th class="px-6 py-3 font-semibold">Date</th>
                            <th class="px-6 py-3 font-semibold">Status</th>
                            <th class="px-6 py-3 text-right font-semibold">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.06]">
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
                        <tr>
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#<?= htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="max-w-[330px] truncate px-6 py-4 text-slate-300"><?= htmlspecialchars($order['products'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500"><?= htmlspecialchars(date('M j, Y', strtotime($order['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-4"><span class="rounded-full px-2.5 py-1 text-[10px] font-semibold <?= $statusClass ?>"><?= htmlspecialchars(ucfirst($order['status']), ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td class="whitespace-nowrap px-6 py-4 text-right font-medium"><?= htmlspecialchars($order['currency'], ENT_QUOTES, 'UTF-8') ?> <?= number_format((float) $order['total_amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </section>
    </main>
    <script src="js/auto-dismiss.js" defer></script>
</body>

</html>
