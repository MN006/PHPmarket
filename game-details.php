<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}
?>
<?php

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
require_once __DIR__ . '/connect.php';
$userId = (int) $_SESSION['id'];
$cartCountStmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(quantity), 0) AS item_count FROM cart_items WHERE user_id = ?');
mysqli_stmt_bind_param($cartCountStmt, 'i', $userId);
mysqli_stmt_execute($cartCountStmt);
$cartCountResult = mysqli_stmt_get_result($cartCountStmt);
$cartCount = (int) (mysqli_fetch_assoc($cartCountResult)['item_count'] ?? 0);
mysqli_stmt_close($cartCountStmt);
$slug = trim($_GET['slug'] ?? '');

if ($slug === '') {
    http_response_code(404);
    exit('Game not found.');
}

$sql = "SELECT id, title, slug, tagline, genre_label, description, price,
               currency, tone, cover_image_url,
               release_date, system_requirements
        FROM games
        WHERE slug = ?
          AND is_published = 1
          AND deleted_at IS NULL
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    http_response_code(500);
    exit('Could not prepare game query.');
}

mysqli_stmt_bind_param($stmt, 's', $slug);

if (!mysqli_stmt_execute($stmt)) {
    http_response_code(500);
    exit('Could not load game.');
}

$result = mysqli_stmt_get_result($stmt);
$game = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$game) {
    http_response_code(404);
    exit('Game not found.');
}

$categorySql = "SELECT c.name, c.slug
                FROM categories AS c
                JOIN game_categories AS gc ON gc.category_id = c.id
                WHERE gc.game_id = ?
                ORDER BY c.sort_order, c.name";

$categoryStmt = mysqli_prepare($conn, $categorySql);

if (!$categoryStmt) {
    http_response_code(500);
    exit('Could not prepare category query.');
}

mysqli_stmt_bind_param($categoryStmt, 'i', $game['id']);

if (!mysqli_stmt_execute($categoryStmt)) {
    http_response_code(500);
    exit('Could not load game categories.');
}

$categoryResult = mysqli_stmt_get_result($categoryStmt);
$gameCategories = mysqli_fetch_all($categoryResult, MYSQLI_ASSOC);
mysqli_stmt_close($categoryStmt);

$tone = $game['tone'] ?? 'orbit';
$allowedTones = ['ember', 'orbit', 'vale', 'rift', 'neon', 'hollow'];
if (!in_array($tone, $allowedTones, true)) {
    $tone = 'orbit';
}

$releaseDate = 'Not announced';
if (!empty($game['release_date']) && strtotime($game['release_date']) !== false) {
    $releaseDate = date('M j, Y', strtotime($game['release_date']));
}

?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title><?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?> — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
    <link rel="stylesheet" href="css/game-details.css">
</head>

<body class="detail-page">
    <header class="border-b border-white/[0.07] bg-[#0b0d12]/95">
        <nav aria-label="Main navigation"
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

            <div class="hidden items-center gap-8 md:flex">
                <a href="#discover" aria-current="page" class="text-sm font-medium text-white">Home</a>
                <a href="orders.php" class="text-sm text-slate-400 transition hover:text-white">Orders</a>
            </div>

            <div class="flex items-center gap-2 sm:gap-3">
                <a href="cart.php" aria-label="Shopping cart, <?= $cartCount ?> items"
                    class="relative grid h-10 w-10 place-items-center rounded-xl text-slate-400 transition hover:bg-white/[0.06] hover:text-white">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5">
                        <path d="M3 4h2l2.1 10.1a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 1.9-1.4L21 8H6" stroke="currentColor"
                            stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="9.5" cy="19" r="1.2" fill="currentColor" />
                        <circle cx="17.5" cy="19" r="1.2" fill="currentColor" />
                    </svg>
                    <span
                        class="absolute right-0.5 top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-violet-500 px-1 text-[9px] font-bold text-white"><?= $cartCount ?></span>
                </a>
                <a href="profile.php" aria-label="Your profile"
                    class="grid h-10 w-10 place-items-center rounded-xl text-slate-400 transition hover:bg-white/[0.06] hover:text-white">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5">
                        <circle cx="12" cy="8" r="3.4" stroke="currentColor" stroke-width="1.7" />
                        <path d="M5.5 20a6.5 6.5 0 0 1 13 0" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" />
                    </svg>
                </a>
                <a href="logout.php" aria-label="Log out"
                    class="hidden h-10 items-center gap-2 rounded-xl px-3 text-sm text-slate-400 transition hover:bg-white/[0.06] hover:text-white sm:flex">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5">
                        <path d="M10 17l5-5-5-5m5 5H3m9-9h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" stroke="currentColor"
                            stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Log out</span>
                </a>
            </div>
        </nav>
    </header>

    <main class="detail-main">
        <nav class="detail-breadcrumbs" aria-label="Breadcrumb">
            <a href="dashboard.php">Store</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Game details</span>
        </nav>

        <section class="detail-hero" aria-labelledby="game-title">
            <div class="detail-art cover cover-<?= htmlspecialchars($tone, ENT_QUOTES, 'UTF-8') ?>" role="img"
                aria-label="<?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?> cover art">
                <?php if (!empty($game['cover_image_url'])): ?>
                <img class="detail-cover-image"
                    src="<?= htmlspecialchars($game['cover_image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="">
                <?php else: ?>
                <span class="detail-art-mark" aria-hidden="true">
                    <?= htmlspecialchars(strtoupper(substr($game['title'], 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php endif; ?>
                <?php if (!empty($game['tagline'])): ?>
                <span class="detail-art-caption"><?= htmlspecialchars($game['tagline'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
                <span class="detail-art-label">GAME COVER</span>
            </div>

            <div class="detail-summary">
                <p class="detail-eyebrow"><?= htmlspecialchars($game['genre_label'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                <h1 id="game-title"><?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="detail-tagline"><?= htmlspecialchars($game['tagline'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                <?php if ($gameCategories): ?>
                <p class="detail-category-list"><span>Categories:</span>
                    <?php foreach ($gameCategories as $index => $category): ?>
                    <?= $index > 0 ? ' · ' : '' ?><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endforeach; ?>
                </p>
                <?php endif; ?>
                <div class="detail-meta">
                    <div><span>Genre</span><strong><?= htmlspecialchars($game['genre_label'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div><span>Release date</span><strong><?= htmlspecialchars($releaseDate, ENT_QUOTES, 'UTF-8') ?></strong></div>
                </div>
            </div>

            <aside class="detail-purchase" aria-label="Purchase game">
                <p class="detail-purchase-label">Get the game</p>
                <p class="detail-price"><span><?= htmlspecialchars($game['currency'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?= number_format((float) $game['price'], 2) ?></p>
                <p class="detail-purchase-note">Digital game · Available after purchase</p>
                <form method="POST" action="cart.php" class="detail-cart-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="game_id" value="<?= (int) $game['id'] ?>">
                    <button class="detail-cart-button" type="submit">Add to cart</button>
                </form>
                <p class="detail-safe-note"><span aria-hidden="true">✓</span> Secure checkout</p>
            </aside>
        </section>

        <div class="detail-content-grid">
            <section class="detail-panel" aria-labelledby="about-title">
                <p class="detail-section-kicker">ABOUT THIS GAME</p>
                <h2 id="about-title">About <?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                <?php if (!empty($game['description'])): ?>
                <p><?= nl2br(htmlspecialchars($game['description'], ENT_QUOTES, 'UTF-8')) ?></p>
                <?php else: ?>
                <p class="detail-disclaimer">A description has not been added yet.</p>
                <?php endif; ?>
            </section>

            <section class="detail-panel detail-requirements" aria-labelledby="requirements-title">
                <p class="detail-section-kicker">GOOD TO KNOW</p>
                <h2 id="requirements-title">Game details</h2>
                <dl>
                    <div>
                        <dt>Format</dt>
                        <dd>Digital game</dd>
                    </div>
                    <div>
                        <dt>Genre</dt>
                        <dd><?= htmlspecialchars($game['genre_label'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Release date</dt>
                        <dd><?= htmlspecialchars($releaseDate, ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                </dl>
                <?php if (!empty($game['system_requirements'])): ?>
                <div class="detail-system-requirements">
                    <h3>System requirements</h3>
                    <p><?= nl2br(htmlspecialchars($game['system_requirements'], ENT_QUOTES, 'UTF-8')) ?></p>
                </div>
                <?php endif; ?>
            </section>
        </div>

        <a class="detail-back-link" href="dashboard.php">← Back to all games</a>
    </main>
</body>

</html>
