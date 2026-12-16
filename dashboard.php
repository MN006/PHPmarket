<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}
?>
<?php

require_once __DIR__ . '/connect.php';

$userId = (int) $_SESSION['id'];
$cartCountStmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(quantity), 0) AS item_count FROM cart_items WHERE user_id = ?');
mysqli_stmt_bind_param($cartCountStmt, 'i', $userId);
mysqli_stmt_execute($cartCountStmt);
$cartCountResult = mysqli_stmt_get_result($cartCountStmt);
$cartCount = (int) (mysqli_fetch_assoc($cartCountResult)['item_count'] ?? 0);
mysqli_stmt_close($cartCountStmt);

$selectedCategory = trim($_GET['category'] ?? '');
$searchTerm = trim($_GET['q'] ?? '');
$searchPattern = '%' . $searchTerm . '%';

$categoryResult = mysqli_query(
    $conn,
    "SELECT id, name, slug FROM categories ORDER BY sort_order, name"
);

if (!$categoryResult) {
    die('Could not load categories.');
}

$categories = mysqli_fetch_all($categoryResult, MYSQLI_ASSOC);

$sql = "SELECT id, title, slug, tagline, genre_label, price, currency,
               tone, cover_image_url
        FROM games
        WHERE is_published = 1
          AND deleted_at IS NULL
          AND (? = '' OR EXISTS (
              SELECT 1
              FROM game_categories AS gc
              JOIN categories AS c ON c.id = gc.category_id
              WHERE gc.game_id = games.id
                AND c.slug = ?
          ))
          AND (? = '' OR title LIKE ? OR genre_label LIKE ? OR tagline LIKE ?)
        ORDER BY is_featured DESC, title";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die('Could not prepare game query.');
}

mysqli_stmt_bind_param(
    $stmt,
    'ssssss',
    $selectedCategory,
    $selectedCategory,
    $searchTerm,
    $searchPattern,
    $searchPattern,
    $searchPattern
);

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$games = mysqli_fetch_all($result, MYSQLI_ASSOC);

?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>Discover games — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
</head>

<body class="flex min-h-screen flex-col bg-[#0b0d12] text-slate-100 antialiased">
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
                <?php if (($_SESSION['role'] ?? '') === 'seller'): ?>
                <a href="seller-dashboard.php" class="text-sm text-slate-400 transition hover:text-white">Seller dashboard</a>
                <?php endif; ?>
                <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                <a href="admin.php" class="text-sm text-slate-400 transition hover:text-white">Admin dashboard</a>
                <?php endif; ?>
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

    <main id="discover" class="mx-auto w-full flex-1 max-w-[1440px] px-4 pb-16 pt-8 sm:px-7 sm:pt-10 lg:px-10">
        <section aria-labelledby="welcome-title" class="mb-8">
            <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Your next favorite
                        starts here</p>
                    <h1 id="welcome-title" class="text-3xl font-bold tracking-tight sm:text-4xl">Discover your next
                        world<span class="text-violet-400">.</span></h1>
                    <p class="mt-2 text-sm text-slate-400">Handpicked adventures, ready when you are.</p>
                </div>
                <form role="search" method="GET"="dashboard.php" class="w-full lg:max-w-md">
                    <?php if ($selectedCategory !== ''): ?>
                    <input type="hidden" name="category"
                        value="<?= htmlspecialchars($selectedCategory, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <label for="game-search" class="sr-only">Search games</label>
                    <div
                        class="flex h-12 items-center gap-3 rounded-xl border border-white/[0.09] bg-[#11141b] px-4 transition focus-within:border-violet-400/60 focus-within:ring-2 focus-within:ring-violet-500/15">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5 shrink-0 text-slate-500">
                            <circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.7" />
                            <path d="m16 16 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                        </svg>
                        <input id="game-search" name="q" type="search"
                            value="<?= htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="Search games…"
                            class="w-full bg-transparent text-sm text-white outline-none placeholder:text-slate-500">
                    </div>
                </form>
            </div>
        </section>

        <section aria-label="Featured game"
            class="relative mb-10 min-h-[230px] overflow-hidden rounded-2xl border border-white/[0.08] bg-gradient-to-br from-[#29204b] via-[#252144] to-[#121724] sm:min-h-[260px]">
            <div aria-hidden="true" class="featured-orb absolute -right-10 -top-24 h-[360px] w-[360px] rounded-full">
            </div>
            <div aria-hidden="true"
                class="absolute right-[17%] top-1/2 hidden h-40 w-40 -translate-y-1/2 rotate-12 rounded-[36px] border border-white/15 bg-white/[0.04] shadow-2xl backdrop-blur-sm md:block">
            </div>
            <div
                class="relative flex min-h-[230px] max-w-xl flex-col items-start justify-center p-6 sm:min-h-[260px] sm:p-10">
                <span
                    class="mb-4 rounded-full border border-violet-300/20 bg-violet-300/10 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.16em] text-violet-200">Featured
                    this week</span>
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Beyond the<br class="sm:hidden"> frontier</h2>
                <p class="mt-3 max-w-sm text-sm leading-6 text-slate-300">A quiet signal. An uncharted system. A story
                    that's yours to find.</p>
                <a href="#games"
                    class="mt-5 inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-[#17131f] transition hover:bg-violet-100">Explore
                    the collection <span aria-hidden="true">→</span></a>
            </div>
            <span aria-hidden="true"
                class="absolute bottom-5 right-6 hidden font-mono text-[10px] tracking-[0.3em] text-violet-100/40 md:block">SECTOR
                09 · 24° 18′</span>
        </section>

        <div class="grid gap-8 lg:grid-cols-[210px_minmax(0,1fr)] lg:gap-10">
            <aside aria-labelledby="categories-heading" class="lg:pt-1">
                <h2 id="categories-heading"
                    class="mb-3 text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Categories</h2>
                <nav aria-label="Game categories"
                    class="flex gap-2 overflow-x-auto pb-2 lg:flex-col lg:gap-1 lg:overflow-visible lg:pb-0">
                    <?php $allGamesActive = $selectedCategory === ''; ?>
                    <a href="dashboard.php" <?= $allGamesActive ? 'aria-current="page"' : '' ?>
                        class="shrink-0 rounded-lg px-3 py-2.5 text-sm transition <?= $allGamesActive ? 'bg-violet-500/15 font-medium text-violet-200' : 'text-slate-400 hover:bg-white/[0.04] hover:text-white' ?>">
                        <?php if ($allGamesActive): ?><span aria-hidden="true"
                            class="mr-2 text-violet-400">✦</span><?php endif; ?>All games
                    </a>
                    <?php foreach ($categories as $category): ?>
                    <?php $isCategoryActive = $selectedCategory === $category['slug']; ?>
                    <a href="dashboard.php?category=<?= rawurlencode($category['slug']) ?>"
                        <?= $isCategoryActive ? 'aria-current="page"' : '' ?>
                        class="shrink-0 rounded-lg px-3 py-2.5 text-sm transition <?= $isCategoryActive ? 'bg-violet-500/15 font-medium text-violet-200' : 'text-slate-400 hover:bg-white/[0.04] hover:text-white' ?>">
                        <?php if ($isCategoryActive): ?><span aria-hidden="true"
                            class="mr-2 text-violet-400">✦</span><?php endif; ?><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <?php endforeach; ?>
                </nav>
                <div class="mt-7 hidden rounded-xl border border-white/[0.07] bg-[#10131a] p-4 lg:block">
                    <p class="text-xs font-semibold text-slate-200">Good games, good company.</p>
                    <p class="mt-1.5 text-xs leading-5 text-slate-500">Find a new favorite and make tonight yours.</p>
                </div>
            </aside>

            <section id="games" aria-labelledby="games-heading">
                <div class="mb-5 flex items-end justify-between gap-4">
                    <div>
                        <h2 id="games-heading" class="text-xl font-semibold tracking-tight">Popular right now</h2>
                        <p class="mt-1 text-xs text-slate-500">A few worlds worth stepping into</p>
                    </div>
                    <a href="#games"
                        class="shrink-0 text-xs font-medium text-violet-300 transition hover:text-violet-200">View all
                        <span aria-hidden="true">→</span></a>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <?php foreach ($games as $game): ?>
                    <article
                        class="group overflow-hidden rounded-xl border border-white/[0.07] bg-[#11141b] transition duration-200 hover:-translate-y-1 hover:border-violet-400/25 hover:shadow-xl hover:shadow-black/20">
                        <div class="cover cover-<?= htmlspecialchars($game['tone'], ENT_QUOTES, 'UTF-8') ?> relative flex aspect-[1.72/1] items-end overflow-hidden p-4 sm:p-5"
                            role="img"
                            aria-label="<?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?> cover artwork, a stylized original color illustration">
                            <span aria-hidden="true"
                                class="cover-mark absolute right-7 top-1/2 -translate-y-1/2 text-[100px] font-black leading-none text-white/[0.14] sm:text-[116px]"><?= htmlspecialchars(strtoupper(substr($game['title'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                            <div aria-hidden="true"
                                class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/10 to-transparent">
                            </div>
                            <div class="relative z-10">
                                <p class="mb-1 text-[9px] font-semibold tracking-[0.22em] text-white/65">
                                    <?= htmlspecialchars($game['tagline'], ENT_QUOTES, 'UTF-8') ?></p>
                                <h3 class="text-xl font-bold tracking-tight text-white">
                                    <?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-3 p-4">
                            <div class="min-w-0">
                                <p class="truncate text-xs text-slate-500">
                                    <?= htmlspecialchars($game['genre_label'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="mt-1 text-sm font-semibold text-slate-100">
                                    <?= htmlspecialchars($game['currency'], ENT_QUOTES, 'UTF-8') ?>
                                    <?= number_format((float) $game['price'], 2) ?>
                                </p>
                            </div>
                            <a href="game-details.php?slug=<?= rawurlencode($game['slug']) ?>"
                                aria-label="View <?= htmlspecialchars($game['title'], ENT_QUOTES, 'UTF-8') ?>"
                                class="shrink-0 rounded-lg border border-white/10 px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-violet-400/40 hover:bg-violet-500/10 hover:text-white">View
                                game</a>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </main>

    <footer class="mt-auto border-t border-white/[0.07] bg-[#090b10] text-slate-400">
        <div class="mx-auto max-w-[1440px] px-4 py-12 sm:px-7 sm:py-16 lg:px-10">
            <!-- Main Footer Columns -->
            <div class="grid grid-cols-1 gap-10 md:grid-cols-2 lg:grid-cols-5 lg:gap-8">
                <!-- Brand & Mission Column -->
                <div class="lg:col-span-2">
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
                        <span class="text-lg font-bold tracking-tight text-white">playforge<span
                                class="text-violet-400">.</span></span>
                    </a>
                    <p class="mt-4 max-w-sm text-sm leading-6 text-slate-400">
                        Your curated gateway to independent and blockbuster digital adventures. Handpicked worlds,
                        instant game keys, and a community of passionate players.
                    </p>

                    <!-- Newsletter Form -->
                    <div class="mt-6">
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-300">Stay in the loop</p>
                        <form action="#newsletter" class="mt-2.5 flex max-w-sm items-center gap-2"
                            onsubmit="event.preventDefault();">
                            <label for="footer-email" class="sr-only">Email address</label>
                            <input id="footer-email" type="email" placeholder="Enter your email"
                                class="h-10 w-full rounded-lg border border-white/[0.08] bg-[#11141b] px-3.5 text-xs text-white placeholder-slate-500 outline-none transition focus:border-violet-400/60 focus:ring-1 focus:ring-violet-400/60"
                                required>
                            <button type="submit"
                                class="shrink-0 rounded-lg bg-violet-500 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-violet-600 focus:outline-none focus:ring-2 focus:ring-violet-400/40">
                                Join
                            </button>
                        </form>
                    </div>

                    <!-- Social Channels -->
                    <div class="mt-6 flex items-center gap-2">
                        <a href="#discord" aria-label="Playforge Discord Community"
                            class="grid h-9 w-9 place-items-center rounded-lg border border-white/[0.07] bg-white/[0.02] text-slate-400 transition hover:border-violet-400/40 hover:bg-violet-500/10 hover:text-white">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028 14.09 14.09 0 0 0 1.226-1.994.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.929 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.894.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.956 2.418-2.157 2.418zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.946 2.418-2.157 2.418z" />
                            </svg>
                        </a>
                        <a href="#twitter" aria-label="Playforge on X"
                            class="grid h-9 w-9 place-items-center rounded-lg border border-white/[0.07] bg-white/[0.02] text-slate-400 transition hover:border-violet-400/40 hover:bg-violet-500/10 hover:text-white">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
                            </svg>
                        </a>
                        <a href="#twitch" aria-label="Playforge on Twitch"
                            class="grid h-9 w-9 place-items-center rounded-lg border border-white/[0.07] bg-white/[0.02] text-slate-400 transition hover:border-violet-400/40 hover:bg-violet-500/10 hover:text-white">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M11.571 4.714h1.715v5.143H11.57zm4.715 0H18v5.143h-1.714zM6 0L1.714 4.286v15.428h5.143V24l4.286-4.286h3.428L22.286 12V0zm14.571 11.143l-3.428 3.428h-3.429l-3 3v-3H6.857V1.714h13.714Z" />
                            </svg>
                        </a>
                        <a href="#youtube" aria-label="Playforge on YouTube"
                            class="grid h-9 w-9 place-items-center rounded-lg border border-white/[0.07] bg-white/[0.02] text-slate-400 transition hover:border-violet-400/40 hover:bg-violet-500/10 hover:text-white">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Column 2: Discover / Market -->
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-200">Discover</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li><a href="#games" class="transition hover:text-white">Popular Games</a></li>
                        <li><a href="#games" class="transition hover:text-white">New Releases</a></li>
                        <li><a href="#games" class="transition hover:text-white">Special Offers & Deals</a></li>
                        <li><a href="#games" class="transition hover:text-white">Curated Collections</a></li>
                        <li><a href="#games" class="transition hover:text-white">Indie Spotlights</a></li>
                        <li><a href="#games" class="transition hover:text-white">Upcoming Worlds</a></li>
                    </ul>
                </div>

                <!-- Column 3: Support -->
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-200">Support</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li><a href="#support" class="transition hover:text-white">Help Center & FAQ</a></li>
                        <li><a href="orders.php" class="transition hover:text-white">Order Tracking</a></li>
                        <li><a href="#refunds" class="transition hover:text-white">Refund Policy</a></li>
                        <li><a href="#redeem" class="transition hover:text-white">Redeem Game Code</a></li>
                        <li><a href="#requirements" class="transition hover:text-white">System Requirements</a></li>
                        <li><a href="#contact" class="transition hover:text-white">Contact Support</a></li>
                    </ul>
                </div>

                <!-- Column 4: Platform -->
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-200">Platform</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li><a href="#about" class="transition hover:text-white">About Playforge</a></li>
                        <li><a href="#publishers" class="transition hover:text-white">Developer Portal</a></li>
                        <li><a href="#careers" class="inline-flex items-center gap-2 transition hover:text-white">
                                Careers
                                <span
                                    class="rounded bg-violet-400/15 px-1.5 py-0.5 text-[10px] font-medium text-violet-300">Hiring</span>
                            </a></li>
                        <li><a href="#press" class="transition hover:text-white">Press Kit</a></li>
                        <li><a href="#community" class="transition hover:text-white">Community Guidelines</a></li>
                        <li><a href="#security" class="transition hover:text-white">Security & Fair Play</a></li>
                    </ul>
                </div>
            </div>

            <!-- Bottom Sub-Footer -->
            <div
                class="mt-12 flex flex-col items-center justify-between gap-6 border-t border-white/[0.07] pt-8 sm:flex-row sm:gap-4">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-500">
                    <p>© <?= date('Y') ?> Playforge, Inc. All rights reserved.</p>
                    <div
                        class="flex items-center gap-1.5 rounded-full border border-white/[0.06] bg-white/[0.02] px-2.5 py-1 text-slate-400">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span class="text-[11px]">All systems operational</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-5 text-xs text-slate-500">
                    <a href="#privacy" class="transition hover:text-slate-300">Privacy Policy</a>
                    <a href="#terms" class="transition hover:text-slate-300">Terms of Service</a>
                    <a href="#cookies" class="transition hover:text-slate-300">Cookie Preferences</a>
                    <div
                        class="flex items-center gap-1.5 rounded-md border border-white/[0.06] bg-white/[0.02] px-2.5 py-1 text-slate-400">
                        <svg class="h-3.5 w-3.5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.7">
                            <circle cx="12" cy="12" r="10" />
                            <path
                                d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z" />
                        </svg>
                        <span class="text-[11px] font-medium">EN · USD ($)</span>
                    </div>
                </div>
            </div>
        </div>
    </footer>
</body>

</html>
