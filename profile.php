<?php
session_start();

if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
    header('Location: signin.php');
    exit;
}

require_once __DIR__ . '/connect.php';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$userId = (int) $_SESSION['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Your form expired. Reload and try again.';
    } elseif ($action === 'update_profile') {
        $fullName = trim(is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : '');
        $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');

        if ($fullName === '' || strlen($fullName) > 120) {
            $error = 'Enter a name that is no longer than 120 characters.';
        } elseif (strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address (191 characters maximum).';
        } else {
            try {
                $updateStmt = mysqli_prepare(
                    $conn,
                    'UPDATE users SET full_name = ?, email = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND deleted_at IS NULL'
                );
                mysqli_stmt_bind_param($updateStmt, 'ssi', $fullName, $email, $userId);
                mysqli_stmt_execute($updateStmt);
                mysqli_stmt_close($updateStmt);
                $_SESSION['email'] = $email;
                header('Location: profile.php?profile_updated=1');
                exit;
            } catch (Throwable $exception) {
                $error = 'Could not save your profile. That email address may already be in use.';
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if (strlen($newPassword) < 8 || strlen($newPassword) > 255) {
            $error = 'Your new password must be at least 8 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'The new passwords do not match.';
        } else {
            try {
                $passwordStmt = mysqli_prepare($conn, 'SELECT password_hash FROM users WHERE id = ? AND deleted_at IS NULL');
                mysqli_stmt_bind_param($passwordStmt, 'i', $userId);
                mysqli_stmt_execute($passwordStmt);
                $account = mysqli_fetch_assoc(mysqli_stmt_get_result($passwordStmt));
                mysqli_stmt_close($passwordStmt);

                if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
                    throw new RuntimeException('Your current password is incorrect.');
                }

                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $savePasswordStmt = mysqli_prepare(
                    $conn,
                    'UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL'
                );
                mysqli_stmt_bind_param($savePasswordStmt, 'si', $passwordHash, $userId);
                mysqli_stmt_execute($savePasswordStmt);
                mysqli_stmt_close($savePasswordStmt);
                header('Location: profile.php?password_updated=1');
                exit;
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                $error = 'Could not update your password. Please try again.';
            }
        }
    } else {
        $error = 'Unknown profile action.';
    }
}

$profileStmt = mysqli_prepare(
    $conn,
    'SELECT full_name, email, role, created_at FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1'
);
mysqli_stmt_bind_param($profileStmt, 'i', $userId);
mysqli_stmt_execute($profileStmt);
$profile = mysqli_fetch_assoc(mysqli_stmt_get_result($profileStmt));
mysqli_stmt_close($profileStmt);

if (!$profile) {
    session_destroy();
    header('Location: signin.php');
    exit;
}

$displayName = trim((string) ($profile['full_name'] ?? '')) ?: 'Your profile';
$initial = strtoupper(function_exists('mb_substr') ? mb_substr($displayName, 0, 1, 'UTF-8') : substr($displayName, 0, 1));
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>My profile — Playforge</title>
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
                <a href="dashboard.php" class="text-xs font-medium text-slate-300 transition hover:text-white">Storefront</a>
                <a href="orders.php" class="text-xs font-medium text-slate-400 transition hover:text-white">Orders</a>
                <a href="logout.php" class="text-xs font-medium text-slate-400 transition hover:text-white">Log out</a>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-5xl px-4 pb-14 pt-8 sm:px-7 sm:pt-10">
        <section class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-center">
            <div class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl border border-violet-300/20 bg-violet-400/10 text-2xl font-bold text-violet-200 shadow-lg shadow-violet-950/20">
                <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Account</p>
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">My profile<span class="text-violet-400">.</span></h1>
                <p class="mt-2 text-sm text-slate-400">Manage your account details and password.</p>
            </div>
            <span class="rounded-full border border-violet-300/15 bg-violet-300/10 px-3 py-1.5 text-xs font-semibold capitalize text-violet-200 sm:ml-auto">
                <?= htmlspecialchars($profile['role'], ENT_QUOTES, 'UTF-8') ?> account
            </span>
        </section>

        <?php if (!empty($_GET['profile_updated'])): ?>
        <div data-auto-dismiss="5000" role="status" aria-live="polite" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 shadow-lg shadow-emerald-950/10">
            <span>Profile details saved.</span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-emerald-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php elseif (!empty($_GET['password_updated'])): ?>
        <div data-auto-dismiss="5000" role="status" aria-live="polite" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 shadow-lg shadow-emerald-950/10">
            <span>Password updated successfully.</span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-emerald-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php elseif ($error !== ''): ?>
        <div data-auto-dismiss="9000" role="alert" aria-live="assertive" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 shadow-lg shadow-rose-950/10">
            <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-rose-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php endif; ?>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.2fr)_minmax(300px,0.8fr)]">
            <section class="rounded-2xl border border-white/[0.07] bg-[#11141b] p-5 sm:p-7">
                <div class="mb-6">
                    <h2 class="text-lg font-semibold">Profile details</h2>
                    <p class="mt-1 text-sm text-slate-500">Update the name and email address associated with your account.</p>
                </div>
                <form method="POST" action="profile.php" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_profile">
                    <label class="block text-sm font-medium text-slate-300" for="full_name">Full name
                        <input id="full_name" name="full_name" maxlength="120" required autocomplete="name" value="<?= htmlspecialchars((string) ($profile['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded-xl border border-white/10 bg-[#0b0d12] px-4 py-3 text-sm text-white outline-none transition placeholder:text-slate-600 focus:border-violet-400/60 focus:ring-2 focus:ring-violet-500/15">
                    </label>
                    <label class="block text-sm font-medium text-slate-300" for="email">Email address
                        <input id="email" type="email" name="email" maxlength="191" required autocomplete="email" value="<?= htmlspecialchars($profile['email'], ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded-xl border border-white/10 bg-[#0b0d12] px-4 py-3 text-sm text-white outline-none transition placeholder:text-slate-600 focus:border-violet-400/60 focus:ring-2 focus:ring-violet-500/15">
                    </label>
                    <div class="flex flex-col gap-3 border-t border-white/[0.07] pt-5 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs text-slate-500">Member since <?= htmlspecialchars(date('M Y', strtotime($profile['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                        <button type="submit" class="rounded-xl bg-violet-500 px-5 py-3 text-sm font-semibold text-white shadow-lg shadow-violet-950/20 transition hover:bg-violet-600">Save profile</button>
                    </div>
                </form>
            </section>

            <section class="h-fit rounded-2xl border border-white/[0.07] bg-[#11141b] p-5 sm:p-7">
                <div class="mb-6">
                    <h2 class="text-lg font-semibold">Change password</h2>
                    <p class="mt-1 text-sm text-slate-500">Confirm your current password before choosing a new one.</p>
                </div>
                <form method="POST" action="profile.php" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="change_password">
                    <label class="block text-sm font-medium text-slate-300" for="current_password">Current password
                        <input id="current_password" type="password" name="current_password" required autocomplete="current-password" class="mt-2 w-full rounded-xl border border-white/10 bg-[#0b0d12] px-4 py-3 text-sm text-white outline-none transition focus:border-violet-400/60 focus:ring-2 focus:ring-violet-500/15">
                    </label>
                    <label class="block text-sm font-medium text-slate-300" for="new_password">New password
                        <input id="new_password" type="password" name="new_password" minlength="8" maxlength="255" required autocomplete="new-password" class="mt-2 w-full rounded-xl border border-white/10 bg-[#0b0d12] px-4 py-3 text-sm text-white outline-none transition focus:border-violet-400/60 focus:ring-2 focus:ring-violet-500/15">
                    </label>
                    <label class="block text-sm font-medium text-slate-300" for="confirm_password">Confirm new password
                        <input id="confirm_password" type="password" name="confirm_password" minlength="8" maxlength="255" required autocomplete="new-password" class="mt-2 w-full rounded-xl border border-white/10 bg-[#0b0d12] px-4 py-3 text-sm text-white outline-none transition focus:border-violet-400/60 focus:ring-2 focus:ring-violet-500/15">
                    </label>
                    <button type="submit" class="w-full rounded-xl border border-white/10 bg-white/[0.04] px-5 py-3 text-sm font-semibold text-slate-200 transition hover:border-violet-400/30 hover:bg-violet-500/10 hover:text-white">Update password</button>
                </form>
            </section>
        </div>
    </main>
    <script src="js/auto-dismiss.js" defer></script>
</body>

</html>
