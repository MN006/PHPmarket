<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
require_once __DIR__ . '/connect.php';
$userId = (int) $_SESSION['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Your form expired. Reload the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'add') {
                $gameId = filter_var($_POST['game_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                if ($gameId < 1) {
                    throw new RuntimeException('That game could not be added.');
                }
                $gameStmt = mysqli_prepare(
                    $conn,
                    'SELECT id FROM games WHERE id = ? AND is_published = 1 AND deleted_at IS NULL LIMIT 1'
                );
                mysqli_stmt_bind_param($gameStmt, 'i', $gameId);
                mysqli_stmt_execute($gameStmt);
                $availableGame = mysqli_fetch_assoc(mysqli_stmt_get_result($gameStmt));
                mysqli_stmt_close($gameStmt);
                if (!$availableGame) {
                    throw new RuntimeException('This game is no longer available.');
                }

                $addStmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO cart_items (user_id, game_id, quantity) VALUES (?, ?, 1)
                     ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + 1, 99)'
                );
                mysqli_stmt_bind_param($addStmt, 'ii', $userId, $gameId);
                mysqli_stmt_execute($addStmt);
                mysqli_stmt_close($addStmt);
                header('Location: cart.php?added=1');
                exit;
            }

            if ($action === 'remove') {
                $gameId = filter_var($_POST['game_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                $removeStmt = mysqli_prepare($conn, 'DELETE FROM cart_items WHERE user_id = ? AND game_id = ?');
                mysqli_stmt_bind_param($removeStmt, 'ii', $userId, $gameId);
                mysqli_stmt_execute($removeStmt);
                mysqli_stmt_close($removeStmt);
                header('Location: cart.php');
                exit;
            }

            if ($action === 'quantity') {
                $gameId = filter_var($_POST['game_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
                if ($gameId < 1 || $quantity === false || $quantity < 1 || $quantity > 99) {
                    throw new RuntimeException('Quantity must be between 1 and 99.');
                }
                $quantityStmt = mysqli_prepare(
                    $conn,
                    'UPDATE cart_items SET quantity = ? WHERE user_id = ? AND game_id = ?'
                );
                mysqli_stmt_bind_param($quantityStmt, 'iii', $quantity, $userId, $gameId);
                mysqli_stmt_execute($quantityStmt);
                mysqli_stmt_close($quantityStmt);
                header('Location: cart.php');
                exit;
            }

            if ($action === 'checkout') {
                $transactionStarted = false;
                try {
                    mysqli_begin_transaction($conn);
                    $transactionStarted = true;
                    $cartStmt = mysqli_prepare(
                        $conn,
                        'SELECT ci.game_id, ci.quantity, g.seller_id, g.title, g.price, g.currency,
                                g.is_published, g.deleted_at
                         FROM cart_items AS ci
                         LEFT JOIN games AS g ON g.id = ci.game_id
                         WHERE ci.user_id = ? FOR UPDATE'
                    );
                    mysqli_stmt_bind_param($cartStmt, 'i', $userId);
                    mysqli_stmt_execute($cartStmt);
                    $cartResult = mysqli_stmt_get_result($cartStmt);
                    $items = mysqli_fetch_all($cartResult, MYSQLI_ASSOC);
                    mysqli_stmt_close($cartStmt);

                    if (!$items) {
                        throw new RuntimeException('Your cart is empty.');
                    }

                    $currency = null;
                    $subtotal = 0.0;
                    foreach ($items as $item) {
                        if ($item['title'] === null || (int) $item['is_published'] !== 1 || $item['deleted_at'] !== null) {
                            throw new RuntimeException('Remove unavailable games from your cart before checking out.');
                        }
                        if ($currency !== null && $currency !== $item['currency']) {
                            throw new RuntimeException('All games in one order must use the same currency.');
                        }
                        $currency = $item['currency'];
                        $subtotal += round((float) $item['price'] * (int) $item['quantity'], 2);
                    }

                    $orderNumber = 'PF-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $orderStmt = mysqli_prepare(
                        $conn,
                        "INSERT INTO orders (order_number, user_id, status, subtotal, discount_total, tax_total,
                                             total_amount, currency)
                         VALUES (?, ?, 'pending', ?, 0, 0, ?, ?)"
                    );
                    mysqli_stmt_bind_param($orderStmt, 'sidds', $orderNumber, $userId, $subtotal, $subtotal, $currency);
                    mysqli_stmt_execute($orderStmt);
                    $orderId = mysqli_insert_id($conn);
                    mysqli_stmt_close($orderStmt);

                    $itemStmt = mysqli_prepare(
                        $conn,
                        'INSERT INTO order_items (order_id, game_id, seller_id, game_title, quantity,
                                                  unit_price, discount_amount, line_total)
                         VALUES (?, ?, ?, ?, ?, ?, 0, ?)'
                    );
                    foreach ($items as $item) {
                        $gameId = (int) $item['game_id'];
                        $sellerId = $item['seller_id'] === null ? null : (int) $item['seller_id'];
                        $title = $item['title'];
                        $quantity = (int) $item['quantity'];
                        $unitPrice = (float) $item['price'];
                        $lineTotal = round($unitPrice * $quantity, 2);
                        mysqli_stmt_bind_param(
                            $itemStmt,
                            'iiisidd',
                            $orderId, $gameId, $sellerId, $title, $quantity, $unitPrice, $lineTotal
                        );
                        mysqli_stmt_execute($itemStmt);
                    }
                    mysqli_stmt_close($itemStmt);

                    $clearStmt = mysqli_prepare($conn, 'DELETE FROM cart_items WHERE user_id = ?');
                    mysqli_stmt_bind_param($clearStmt, 'i', $userId);
                    mysqli_stmt_execute($clearStmt);
                    mysqli_stmt_close($clearStmt);

                    mysqli_commit($conn);
                    $transactionStarted = false;
                    header('Location: orders.php?placed=' . rawurlencode($orderNumber));
                    exit;
                } catch (Throwable $exception) {
                    if ($transactionStarted) {
                        mysqli_rollback($conn);
                    }
                    throw $exception;
                }
            }

            throw new RuntimeException('Unknown cart action.');
        } catch (Throwable $exception) {
            $error = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Could not update your cart. Please try again.';
        }
    }
}

$cartStmt = mysqli_prepare(
    $conn,
    'SELECT ci.game_id, ci.quantity, g.title, g.price, g.currency, g.cover_image_url, g.is_published, g.deleted_at
     FROM cart_items AS ci
     LEFT JOIN games AS g ON g.id = ci.game_id
     WHERE ci.user_id = ? ORDER BY ci.added_at DESC'
);
mysqli_stmt_bind_param($cartStmt, 'i', $userId);
mysqli_stmt_execute($cartStmt);
$cartResult = mysqli_stmt_get_result($cartStmt);
$cartItems = mysqli_fetch_all($cartResult, MYSQLI_ASSOC);
mysqli_stmt_close($cartStmt);

$subtotal = 0.0;
$currencies = [];
foreach ($cartItems as $item) {
    if ($item['title'] !== null && (int) $item['is_published'] === 1 && $item['deleted_at'] === null) {
        $subtotal += round((float) $item['price'] * (int) $item['quantity'], 2);
        $currencies[$item['currency']] = true;
    }
}
$currencyMismatch = count($currencies) > 1;
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>Your cart — Playforge</title>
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
                <a href="orders.php" class="text-xs font-medium text-slate-300 transition hover:text-white">My orders</a>
                <a href="profile.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Profile</a>
                <a href="logout.php" class="text-xs font-medium text-slate-400 transition hover:text-white">Log out</a>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-6xl px-4 pb-14 pt-8 sm:px-7 sm:pt-10">
        <div class="mb-7">
            <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Store</p>
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">Your cart<span class="text-violet-400">.</span></h1>
            <p class="mt-2 text-sm text-slate-400">Review your games before placing the order.</p>
        </div>

        <?php if (isset($_GET['added'])): ?>
        <div data-auto-dismiss="5000" role="status" aria-live="polite" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 shadow-lg shadow-emerald-950/10">
            <span>Game added to your cart.</span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-emerald-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
        <div data-auto-dismiss="9000" role="alert" aria-live="assertive" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 shadow-lg shadow-rose-950/10">
            <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-rose-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php endif; ?>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.35fr)_minmax(340px,0.9fr)]">
            <section class="overflow-hidden rounded-2xl border border-white/[0.07] bg-[#11141b]">
                <?php if (!$cartItems): ?>
                <div class="px-6 py-16 text-center">
                    <p class="text-sm font-medium text-slate-200">Your cart is empty.</p>
                    <a href="dashboard.php" class="mt-4 inline-block text-sm font-medium text-violet-300 hover:text-violet-200">Browse games</a>
                </div>
                <?php else: ?>
                <ul class="divide-y divide-white/[0.06]">
                    <?php foreach ($cartItems as $item): ?>
                    <?php $available = $item['title'] !== null && (int) $item['is_published'] === 1 && $item['deleted_at'] === null; ?>
                    <li class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 items-center gap-4">
                            <?php if (!empty($item['cover_image_url'])): ?>
                            <img src="<?= htmlspecialchars($item['cover_image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-16 w-16 shrink-0 rounded-xl border border-white/[0.08] object-cover">
                            <?php else: ?>
                            <div aria-hidden="true" class="grid h-16 w-16 shrink-0 place-items-center rounded-xl border border-white/[0.08] bg-violet-500/10 text-xl text-violet-300">✦</div>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <h2 class="truncate font-semibold text-white"><?= htmlspecialchars($item['title'] ?? 'Unavailable game', ENT_QUOTES, 'UTF-8') ?></h2>
                                <?php if ($available): ?>
                                <p class="mt-1 text-xs text-slate-500"><?= htmlspecialchars($item['currency'], ENT_QUOTES, 'UTF-8') ?> <?= number_format((float) $item['price'], 2) ?> each</p>
                                <?php else: ?>
                                <p class="mt-1 text-xs text-rose-300">This game is no longer available. Remove it to continue.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="flex items-center gap-4">
                            <?php if ($available): ?>
                            <form method="POST" action="cart.php" class="flex items-center gap-2">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="quantity">
                                <input type="hidden" name="game_id" value="<?= (int) $item['game_id'] ?>">
                                <label class="sr-only" for="quantity-<?= (int) $item['game_id'] ?>">Quantity</label>
                                <input id="quantity-<?= (int) $item['game_id'] ?>" type="number" name="quantity" min="1" max="99" value="<?= (int) $item['quantity'] ?>" class="w-20 rounded-lg border border-white/10 bg-[#0b0d12] px-2 py-2 text-sm text-white">
                                <button class="text-xs font-medium text-violet-300 hover:text-violet-200">Update</button>
                            </form>
                            <?php endif; ?>
                            <form method="POST" action="cart.php">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="game_id" value="<?= (int) $item['game_id'] ?>">
                                <button class="text-xs font-medium text-rose-300 hover:text-rose-200">Remove</button>
                            </form>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </section>

            <aside class="h-fit rounded-2xl border border-white/[0.07] bg-[#11141b] p-5">
                <h2 class="text-base font-semibold">Order summary</h2>
                <div class="mt-5 flex justify-between border-t border-white/[0.07] pt-4 text-sm">
                    <span class="text-slate-400">Subtotal</span>
                    <span class="font-semibold"><?= $currencies ? htmlspecialchars((string) array_key_first($currencies), ENT_QUOTES, 'UTF-8') : 'USD' ?> <?= number_format($subtotal, 2) ?></span>
                </div>
                <?php if ($currencyMismatch): ?>
                <p class="mt-3 text-xs text-rose-300">Your cart has more than one currency. Keep items in a single currency to place one order.</p>
                <?php endif; ?>
                <p class="mt-4 text-xs leading-5 text-slate-500">This demo creates a pending order only. No payment is collected.</p>
                <?php $hasUnavailable = count(array_filter($cartItems, static fn($item) => $item['title'] === null || (int) $item['is_published'] !== 1 || $item['deleted_at'] !== null)) > 0; ?>
                <?php if ($cartItems && !$currencyMismatch && !$hasUnavailable): ?>
                <form method="POST" action="cart.php" class="mt-5 space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="checkout">
                    <fieldset class="space-y-3">
                        <legend class="text-sm font-semibold text-white">Billing address</legend>
                        <p class="text-xs leading-5 text-slate-400">Demo only. These address fields are not submitted or saved. Enter placeholder details.</p>
                        <label class="block text-xs text-slate-400">Full name *
                            <input maxlength="120" autocomplete="off" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                        </label>
                        <label class="block text-xs text-slate-400">Address line 1 *
                            <input maxlength="191" autocomplete="off" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                        </label>
                        <label class="block text-xs text-slate-400">Address line 2
                            <input maxlength="191" autocomplete="off" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block text-xs text-slate-400">City *
                                <input maxlength="100" autocomplete="off" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </label>
                            <label class="block text-xs text-slate-400">State / region *
                                <input maxlength="100" autocomplete="off" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </label>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block text-xs text-slate-400">Postal code *
                                <input maxlength="32" autocomplete="off" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </label>
                            <label class="block text-xs text-slate-400">Country *
                                <input maxlength="80" autocomplete="off" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </label>
                        </div>
                        <label class="block text-xs text-slate-400">Phone (optional)
                            <input maxlength="32" autocomplete="off" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                        </label>
                    </fieldset>

                    <fieldset class="space-y-3 border-t border-white/[0.07] pt-4">
                        <legend class="text-sm font-semibold text-white">Demo card details</legend>
                        <p class="text-xs leading-5 text-amber-200">Demo only. Do not enter a real card number. These fields are not submitted, checked, or saved. No payment is processed.</p>
                        <label class="block text-xs text-slate-400">Card number
                            <input type="text" inputmode="numeric" maxlength="23" autocomplete="off" placeholder="Demo card number" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block text-xs text-slate-400">Expiration date
                                <input type="text" maxlength="7" autocomplete="off" placeholder="MM / YY" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </label>
                            <label class="block text-xs text-slate-400">Security code
                                <input type="text" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="CVV" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </label>
                        </div>
                        <label class="block text-xs text-slate-400">Name on card
                            <input type="text" autocomplete="off" placeholder="Demo name" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                        </label>
                    </fieldset>

                    <button type="submit" class="w-full rounded-lg bg-violet-500 px-4 py-3 text-sm font-semibold text-white transition hover:bg-violet-600">Place pending order</button>
                </form>
                <?php else: ?>
                <button disabled class="mt-5 w-full cursor-not-allowed rounded-lg bg-violet-500/40 px-4 py-3 text-sm font-semibold text-white/60">Place pending order</button>
                <?php endif; ?>
                <a href="dashboard.php" class="mt-4 block text-center text-xs font-medium text-slate-400 hover:text-white">Continue shopping</a>
            </aside>
        </div>
    </main>
    <script src="js/auto-dismiss.js" defer></script>
</body>

</html>
