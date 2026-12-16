<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'seller') {
    http_response_code(403);
    exit('Forbidden');
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
require_once __DIR__ . '/connect.php';
$sellerId = (int) $_SESSION['id'];

$statsSql = "SELECT
                 COUNT(*) AS total_games,
                 COALESCE(SUM(is_published = 1), 0) AS live_games,
                 COALESCE(SUM(is_published = 0), 0) AS draft_games
             FROM games
             WHERE seller_id = ?
               AND deleted_at IS NULL";
$statsStmt = mysqli_prepare($conn, $statsSql);
if (!$statsStmt) {
    http_response_code(500);
    exit('Could not load seller statistics.');
}
mysqli_stmt_bind_param($statsStmt, 'i', $sellerId);
mysqli_stmt_execute($statsStmt);
$statsResult = mysqli_stmt_get_result($statsStmt);
$stats = mysqli_fetch_assoc($statsResult);
mysqli_stmt_close($statsStmt);

$salesSql = "SELECT
                 COUNT(DISTINCT o.id) AS completed_orders,
                 COALESCE(SUM(oi.quantity), 0) AS units_sold
             FROM order_items AS oi
             JOIN orders AS o ON o.id = oi.order_id
             WHERE oi.seller_id = ?
               AND o.status = 'completed'";
$salesStmt = mysqli_prepare($conn, $salesSql);
if (!$salesStmt) {
    http_response_code(500);
    exit('Could not load sales statistics.');
}
mysqli_stmt_bind_param($salesStmt, 'i', $sellerId);
mysqli_stmt_execute($salesStmt);
$salesResult = mysqli_stmt_get_result($salesStmt);
$sales = mysqli_fetch_assoc($salesResult);
mysqli_stmt_close($salesStmt);

$gamesSql = "SELECT id, title, slug, genre_label, price, currency,
                    is_published, updated_at
             FROM games
             WHERE seller_id = ?
               AND deleted_at IS NULL
             ORDER BY updated_at DESC, id DESC";
$gamesStmt = mysqli_prepare($conn, $gamesSql);
if (!$gamesStmt) {
    http_response_code(500);
    exit('Could not load your games.');
}
mysqli_stmt_bind_param($gamesStmt, 'i', $sellerId);
mysqli_stmt_execute($gamesStmt);
$gamesResult = mysqli_stmt_get_result($gamesStmt);
$sellerGames = mysqli_fetch_all($gamesResult, MYSQLI_ASSOC);
mysqli_stmt_close($gamesStmt);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>Seller dashboard — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
</head>

<body class="min-h-screen bg-[#0b0d12] text-slate-100 antialiased">
    <header class="border-b border-white/[0.07] bg-[#0b0d12]/95">
        <nav aria-label="Seller navigation"
            class="mx-auto flex h-[72px] max-w-[1440px] items-center justify-between px-4 sm:px-7 lg:px-10">
            <a href="dashboard.php" class="flex items-center gap-3" aria-label="Playforge storefront">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-500 text-white shadow-lg shadow-violet-950/40"
                    aria-hidden="true">P</span>
                <span class="text-lg font-bold tracking-tight">playforge<span class="text-violet-400">.</span></span>
            </a>
            <div class="flex items-center gap-3 sm:gap-5">
                <span class="hidden rounded-full border border-violet-300/15 bg-violet-300/10 px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.15em] text-violet-200 sm:inline-flex">Seller workspace</span>
                <a href="dashboard.php" class="text-xs font-medium text-slate-300 transition hover:text-white">View storefront</a>
                <a href="profile.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Profile</a>
                <a href="logout.php" class="rounded-lg border border-white/10 px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-violet-400/40 hover:text-white">Log out</a>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-[1440px] px-4 pb-14 pt-8 sm:px-7 sm:pt-10 lg:px-10">
        <section class="mb-8 flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Seller workspace</p>
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">Your games<span class="text-violet-400">.</span></h1>
                <p class="mt-2 text-sm text-slate-400">Manage your listings and track completed sales.</p>
            </div>
            <p class="text-xs text-slate-500">Signed in as <?= htmlspecialchars($_SESSION['email'] ?? 'seller', ENT_QUOTES, 'UTF-8') ?></p>
        </section>

        <section aria-label="Seller summary" class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <p class="text-xs font-medium text-slate-400">Total listings</p>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= (int) ($stats['total_games'] ?? 0) ?></p>
                <p class="mt-1 text-xs text-slate-500">Your active catalog records</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <p class="text-xs font-medium text-slate-400">Published</p>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= (int) ($stats['live_games'] ?? 0) ?></p>
                <p class="mt-1 text-xs text-emerald-400">Visible in the storefront</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <p class="text-xs font-medium text-slate-400">Completed orders</p>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= (int) ($sales['completed_orders'] ?? 0) ?></p>
                <p class="mt-1 text-xs text-slate-500">Orders containing your games</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <p class="text-xs font-medium text-slate-400">Units sold</p>
                <p class="mt-4 text-2xl font-bold tracking-tight"><?= (int) ($sales['units_sold'] ?? 0) ?></p>
                <p class="mt-1 text-xs text-slate-500">From completed orders</p>
            </article>
        </section>

        <section id="catalog" class="overflow-hidden rounded-2xl border border-white/[0.07] bg-[#11141b]">
            <div class="flex flex-col gap-2 border-b border-white/[0.07] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 class="text-lg font-semibold tracking-tight">Your catalog</h2>
                    <p class="mt-1 text-xs text-slate-500">Only games assigned to your seller account appear here.</p>
                </div>
                <div class="flex items-center gap-4">
                    <span class="text-xs text-slate-500"><?= count($sellerGames) ?> listing<?= count($sellerGames) === 1 ? '' : 's' ?></span>
                    <a href="seller-game.php" class="rounded-lg bg-violet-500 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-violet-600">Add a game</a>
                </div>
            </div>
            <?php if (!$sellerGames): ?>
            <div class="px-6 py-14 text-center">
                <p class="text-sm font-medium text-slate-200">You don’t have any games yet.</p>
                <p class="mt-2 text-xs text-slate-500">When a game is assigned to your account, it will appear here.</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-white/[0.02] text-[10px] uppercase tracking-[0.14em] text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-semibold">Game</th>
                            <th class="px-6 py-3 font-semibold">Genre</th>
                            <th class="px-6 py-3 font-semibold">Price</th>
                            <th class="px-6 py-3 font-semibold">Status</th>
                            <th class="px-6 py-3 font-semibold">Last updated</th>
                            <th class="px-6 py-3 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.06]">
                        <?php foreach ($sellerGames as $game): ?>
                        <tr>
                            <td class="px-6 py-4 font-medium text-slate-100"><?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-4 text-slate-400"><?= htmlspecialchars($game['genre_label'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-300"><?= htmlspecialchars($game['currency'], ENT_QUOTES, 'UTF-8') ?> <?= number_format((float) $game['price'], 2) ?></td>
                            <td class="px-6 py-4">
                                <?php if ((int) $game['is_published'] === 1): ?>
                                <span class="rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-semibold text-emerald-300">Published</span>
                                <?php else: ?>
                                <span class="rounded-full bg-amber-400/10 px-2.5 py-1 text-[10px] font-semibold text-amber-200">Draft</span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500"><?= htmlspecialchars(date('M j, Y', strtotime($game['updated_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-4">
                                    <?php if ((int) $game['is_published'] === 1): ?>
                                    <a href="game-details.php?slug=<?= rawurlencode($game['slug']) ?>" class="font-medium text-slate-400 transition hover:text-white">View</a>
                                    <?php else: ?>
                                    <span class="text-slate-600">Not live</span>
                                    <?php endif; ?>
                                    <a href="seller-game.php?id=<?= (int) $game['id'] ?>" class="font-medium text-violet-300 transition hover:text-violet-200">Edit</a>
                                    <form method="POST" action="seller-game.php" onsubmit="return confirm('Remove this game from your catalog? Existing order history will be kept.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $game['id'] ?>">
                                        <button type="submit" class="font-medium text-rose-300 transition hover:text-rose-200">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </section>
        <p class="mt-5 text-center text-[11px] text-slate-600">Sales statistics include completed orders only.</p>
    </main>
</body>

</html>
