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
$error = '';
$gameId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$form = [
    'title' => '',
    'slug' => '',
    'tagline' => '',
    'genre_label' => '',
    'description' => '',
    'price' => '',
    'currency' => 'USD',
    'tone' => 'orbit',
    'cover_image_url' => '',
    'system_requirements' => '',
    'release_date' => '',
    'is_published' => 1,
];
$selectedCategoryIds = [];
$tones = ['ember', 'orbit', 'vale', 'rift', 'neon', 'hollow'];

$categoryResult = mysqli_query($conn, 'SELECT id, name FROM categories ORDER BY sort_order, name');
if (!$categoryResult) {
    http_response_code(500);
    exit('Could not load categories.');
}
$categories = mysqli_fetch_all($categoryResult, MYSQLI_ASSOC);
$allowedCategoryIds = array_map('intval', array_column($categories, 'id'));

function sellerRequireOwnedGame(mysqli $conn, int $gameId, int $sellerId): void
{
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id FROM games WHERE id = ? AND seller_id = ? AND deleted_at IS NULL FOR UPDATE'
    );
    mysqli_stmt_bind_param($stmt, 'ii', $gameId, $sellerId);
    mysqli_stmt_execute($stmt);
    $ownedGame = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$ownedGame) {
        throw new RuntimeException('That game was not found in your catalog.');
    }
}

function sellerReplaceGameCategories(mysqli $conn, int $gameId, array $categoryIds): void
{
    $deleteStmt = mysqli_prepare($conn, 'DELETE FROM game_categories WHERE game_id = ?');
    mysqli_stmt_bind_param($deleteStmt, 'i', $gameId);
    mysqli_stmt_execute($deleteStmt);
    mysqli_stmt_close($deleteStmt);

    $insertStmt = mysqli_prepare($conn, 'INSERT INTO game_categories (game_id, category_id) VALUES (?, ?)');
    foreach ($categoryIds as $categoryId) {
        mysqli_stmt_bind_param($insertStmt, 'ii', $gameId, $categoryId);
        mysqli_stmt_execute($insertStmt);
    }
    mysqli_stmt_close($insertStmt);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $error = 'Your form expired. Reload the page and try again.';
    } else {
        $action = $_POST['action'] ?? 'save';

        if ($action === 'delete') {
            $gameId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $deleteTransactionStarted = false;
            try {
                if ($gameId < 1) {
                    throw new RuntimeException('Invalid game.');
                }
                mysqli_begin_transaction($conn);
                $deleteTransactionStarted = true;
                sellerRequireOwnedGame($conn, $gameId, $sellerId);
                $deleteStmt = mysqli_prepare(
                    $conn,
                    'UPDATE games SET deleted_at = CURRENT_TIMESTAMP, is_published = 0 WHERE id = ? AND seller_id = ?'
                );
                mysqli_stmt_bind_param($deleteStmt, 'ii', $gameId, $sellerId);
                mysqli_stmt_execute($deleteStmt);
                mysqli_stmt_close($deleteStmt);
                mysqli_commit($conn);
                $deleteTransactionStarted = false;
                header('Location: seller-dashboard.php?removed=1');
                exit;
            } catch (Throwable $exception) {
                if ($deleteTransactionStarted) {
                    mysqli_rollback($conn);
                }
                $error = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Could not remove that game.';
            }
        } else {
            $gameId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            foreach ($form as $key => $default) {
                if ($key === 'is_published') {
                    $form[$key] = isset($_POST['is_published']) ? 1 : 0;
                } else {
                    $form[$key] = trim((string) ($_POST[$key] ?? $default));
                }
            }
            $postedCategoryIds = $_POST['category_ids'] ?? [];
            if (!is_array($postedCategoryIds)) {
                $postedCategoryIds = [];
            }
            $selectedCategoryIds = array_values(array_unique(array_intersect(
                array_map('intval', $postedCategoryIds),
                $allowedCategoryIds
            )));

            $saveTransactionStarted = false;
            try {
                $title = $form['title'];
                $titleLength = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
                if ($title === '' || $titleLength > 160) {
                    throw new RuntimeException('Enter a title up to 160 characters long.');
                }

                $slugSource = $form['slug'] !== '' ? $form['slug'] : $title;
                $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $slugSource), '-'));
                if ($slug === '' || strlen($slug) > 160) {
                    throw new RuntimeException('Enter a valid slug up to 160 characters long.');
                }

                $priceText = $form['price'];
                if (!is_numeric($priceText) || (float) $priceText < 0 || (float) $priceText > 99999999.99) {
                    throw new RuntimeException('Enter a valid price.');
                }
                $price = (float) $priceText;

                $currency = strtoupper($form['currency']);
                if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                    throw new RuntimeException('Currency must be a three-letter code, such as USD.');
                }

                if (!in_array($form['tone'], $tones, true)) {
                    throw new RuntimeException('Choose a valid cover tone.');
                }

                if (strlen($form['tagline']) > 160 || strlen($form['genre_label']) > 120
                    || strlen($form['cover_image_url']) > 500) {
                    throw new RuntimeException('One or more text fields are too long.');
                }

                $releaseDate = null;
                if ($form['release_date'] !== '') {
                    $parsedDate = DateTime::createFromFormat('!Y-m-d', $form['release_date']);
                    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $form['release_date']) {
                        throw new RuntimeException('Enter a valid release date.');
                    }
                    $releaseDate = $form['release_date'];
                }

                $tagline = $form['tagline'] !== '' ? $form['tagline'] : null;
                $genre = $form['genre_label'] !== '' ? $form['genre_label'] : null;
                $description = $form['description'] !== '' ? $form['description'] : null;
                $coverUrl = $form['cover_image_url'] !== '' ? $form['cover_image_url'] : null;
                $requirements = $form['system_requirements'] !== '' ? $form['system_requirements'] : null;
                $isPublished = (int) $form['is_published'];

                mysqli_begin_transaction($conn);
                $saveTransactionStarted = true;
                if ($gameId > 0) {
                    sellerRequireOwnedGame($conn, $gameId, $sellerId);
                    $saveStmt = mysqli_prepare(
                        $conn,
                        'UPDATE games SET title = ?, slug = ?, tagline = ?, genre_label = ?, description = ?,
                         price = ?, currency = ?, tone = ?, cover_image_url = ?,
                         system_requirements = ?, release_date = ?, is_published = ?
                         WHERE id = ? AND seller_id = ? AND deleted_at IS NULL'
                    );
                    mysqli_stmt_bind_param(
                        $saveStmt,
                        'sssssdsssssiii',
                        $title, $slug, $tagline, $genre, $description, $price, $currency,
                        $form['tone'], $coverUrl, $requirements, $releaseDate, $isPublished,
                        $gameId, $sellerId
                    );
                    mysqli_stmt_execute($saveStmt);
                    mysqli_stmt_close($saveStmt);
                } else {
                    $saveStmt = mysqli_prepare(
                        $conn,
                        'INSERT INTO games (seller_id, title, slug, tagline, genre_label, description, price,
                         currency, tone, cover_image_url, system_requirements,
                         release_date, is_published)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    mysqli_stmt_bind_param(
                        $saveStmt,
                        'isssssdsssssi',
                        $sellerId, $title, $slug, $tagline, $genre, $description, $price, $currency,
                        $form['tone'], $coverUrl, $requirements, $releaseDate, $isPublished
                    );
                    mysqli_stmt_execute($saveStmt);
                    $gameId = mysqli_insert_id($conn);
                    mysqli_stmt_close($saveStmt);
                }

                sellerReplaceGameCategories($conn, $gameId, $selectedCategoryIds);
                mysqli_commit($conn);
                $saveTransactionStarted = false;
                header('Location: seller-dashboard.php?saved=1');
                exit;
            } catch (Throwable $exception) {
                if ($saveTransactionStarted) {
                    mysqli_rollback($conn);
                }
                if ($exception instanceof mysqli_sql_exception && (int) $exception->getCode() === 1062) {
                    $error = 'That slug is already in use. Choose a different one.';
                } else {
                    $error = $exception instanceof RuntimeException
                        ? $exception->getMessage()
                        : 'Could not save the game. Check the fields and try again.';
                }
            }
        }
    }
}

if ($gameId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $loadStmt = mysqli_prepare(
        $conn,
        'SELECT title, slug, tagline, genre_label, description, price, currency,
                tone, cover_image_url, system_requirements,
                release_date, is_published
         FROM games WHERE id = ? AND seller_id = ? AND deleted_at IS NULL LIMIT 1'
    );
    mysqli_stmt_bind_param($loadStmt, 'ii', $gameId, $sellerId);
    mysqli_stmt_execute($loadStmt);
    $existingGame = mysqli_fetch_assoc(mysqli_stmt_get_result($loadStmt));
    mysqli_stmt_close($loadStmt);

    if (!$existingGame) {
        http_response_code(404);
        exit('Game not found.');
    }
    $form = array_merge($form, $existingGame);

    $selectedStmt = mysqli_prepare($conn, 'SELECT category_id FROM game_categories WHERE game_id = ?');
    mysqli_stmt_bind_param($selectedStmt, 'i', $gameId);
    mysqli_stmt_execute($selectedStmt);
    $selectedResult = mysqli_stmt_get_result($selectedStmt);
    while ($row = mysqli_fetch_assoc($selectedResult)) {
        $selectedCategoryIds[] = (int) $row['category_id'];
    }
    mysqli_stmt_close($selectedStmt);
}

$isEditing = $gameId > 0;
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title><?= $isEditing ? 'Edit game' : 'Add a game' ?> — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
</head>

<body class="min-h-screen bg-[#0b0d12] text-slate-100 antialiased">
    <header class="border-b border-white/[0.07] bg-[#0b0d12]/95">
        <nav class="mx-auto flex h-[72px] max-w-[1440px] items-center justify-between px-4 sm:px-7 lg:px-10">
            <a href="seller-dashboard.php" class="flex items-center gap-3" aria-label="Seller dashboard">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-500 text-white shadow-lg shadow-violet-950/40" aria-hidden="true">P</span>
                <span class="text-lg font-bold tracking-tight">playforge<span class="text-violet-400">.</span></span>
            </a>
            <div class="flex items-center gap-4">
                <a href="profile.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Profile</a>
                <a href="seller-dashboard.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Back to dashboard</a>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-4xl px-4 pb-14 pt-8 sm:px-7 sm:pt-10">
        <div class="mb-7">
            <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Seller workspace</p>
            <h1 class="text-3xl font-bold tracking-tight"><?= $isEditing ? 'Edit game' : 'Add a game' ?><span class="text-violet-400">.</span></h1>
            <p class="mt-2 text-sm text-slate-400">Add the listing details customers will see in your catalog.</p>
        </div>

        <?php if ($error !== ''): ?>
        <p role="alert" class="mb-5 rounded-lg border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <form method="POST" action="seller-game.php<?= $isEditing ? '?id=' . $gameId : '' ?>" class="space-y-6 rounded-2xl border border-white/[0.07] bg-[#11141b] p-5 sm:p-7">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="save">
            <?php if ($isEditing): ?><input type="hidden" name="id" value="<?= $gameId ?>"><?php endif; ?>

            <div class="grid gap-5 sm:grid-cols-2">
                <label class="block text-xs font-medium text-slate-300">Game title
                    <input name="title" required maxlength="160" value="<?= htmlspecialchars((string) $form['title'], ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300">URL slug <span class="text-slate-500">(optional; defaults from title)</span>
                    <input name="slug" maxlength="160" value="<?= htmlspecialchars((string) $form['slug'], ENT_QUOTES, 'UTF-8') ?>" placeholder="my-new-game" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300">Genre
                    <input name="genre_label" maxlength="120" value="<?= htmlspecialchars((string) ($form['genre_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Action RPG" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300">Tagline
                    <input name="tagline" maxlength="160" value="<?= htmlspecialchars((string) ($form['tagline'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="A signal in the dark" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300">Price
                    <input name="price" type="number" min="0" step="0.01" required value="<?= htmlspecialchars((string) $form['price'], ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300">Currency
                    <input name="currency" maxlength="3" required value="<?= htmlspecialchars((string) $form['currency'], ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm uppercase text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300">Cover tone
                    <select name="tone" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                        <?php foreach ($tones as $tone): ?>
                        <option value="<?= htmlspecialchars($tone, ENT_QUOTES, 'UTF-8') ?>" <?= $form['tone'] === $tone ? 'selected' : '' ?>><?= ucfirst($tone) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block text-xs font-medium text-slate-300 sm:col-span-2">Cover image URL or project path
                    <input name="cover_image_url" maxlength="500" value="<?= htmlspecialchars((string) ($form['cover_image_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="public/assets/images/games/my-game.webp" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
                <label class="block text-xs font-medium text-slate-300 sm:col-span-2">Description
                    <textarea name="description" rows="5" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60"><?= htmlspecialchars((string) ($form['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                </label>
                <label class="block text-xs font-medium text-slate-300 sm:col-span-2">System requirements
                    <textarea name="system_requirements" rows="4" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60"><?= htmlspecialchars((string) ($form['system_requirements'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                </label>
                <label class="block text-xs font-medium text-slate-300">Release date
                    <input name="release_date" type="date" value="<?= htmlspecialchars((string) ($form['release_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2.5 text-sm text-white outline-none focus:border-violet-400/60">
                </label>
            </div>

            <fieldset>
                <legend class="mb-3 text-xs font-medium text-slate-300">Categories</legend>
                <div class="flex flex-wrap gap-3">
                    <?php foreach ($categories as $category): ?>
                    <?php $categoryId = (int) $category['id']; ?>
                    <label class="inline-flex items-center gap-2 rounded-lg border border-white/10 px-3 py-2 text-xs text-slate-300">
                        <input type="checkbox" name="category_ids[]" value="<?= $categoryId ?>" <?= in_array($categoryId, $selectedCategoryIds, true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <label class="inline-flex items-center gap-2 text-sm text-slate-300">
                <input type="checkbox" name="is_published" value="1" <?= (int) $form['is_published'] === 1 ? 'checked' : '' ?>>
                Publish this game in the storefront
            </label>

            <div class="flex flex-wrap items-center gap-3 border-t border-white/[0.07] pt-5">
                <button type="submit" class="rounded-lg bg-violet-500 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-violet-600"><?= $isEditing ? 'Save changes' : 'Create game' ?></button>
                <a href="seller-dashboard.php" class="rounded-lg border border-white/10 px-5 py-2.5 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">Cancel</a>
            </div>
        </form>
    </main>
</body>

</html>
