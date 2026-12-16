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
$message = '';
$currentAdminId = (int) $_SESSION['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $role = $_POST['role'] ?? '';
    $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Your form expired. Reload and try again.';
    } elseif ($userId < 1 || !in_array($role, ['customer', 'seller', 'admin'], true)) {
        $message = 'Choose a valid user and role.';
    } elseif (strlen($fullName) > 120 || $fullName === '') {
        $message = 'Name is required and must be 120 characters or fewer.';
    } elseif (strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Enter a valid email address (191 characters maximum).';
    } elseif ($userId === $currentAdminId && ($role !== 'admin' || $isActive !== 1)) {
        $message = 'You cannot change your own role or deactivate your own account.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $targetStmt = mysqli_prepare(
                $conn,
                'SELECT id, role, is_active FROM users WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
            );
            mysqli_stmt_bind_param($targetStmt, 'i', $userId);
            mysqli_stmt_execute($targetStmt);
            $target = mysqli_fetch_assoc(mysqli_stmt_get_result($targetStmt));
            mysqli_stmt_close($targetStmt);

            if (!$target) {
                throw new RuntimeException('User not found or has been deleted.');
            }

            if ($target['role'] === 'admin' && (int) $target['is_active'] === 1 && ($role !== 'admin' || $isActive !== 1)) {
                $adminsResult = mysqli_query(
                    $conn,
                    "SELECT id FROM users WHERE role = 'admin' AND is_active = 1 AND deleted_at IS NULL FOR UPDATE"
                );
                $activeAdmins = $adminsResult ? mysqli_num_rows($adminsResult) : 0;
                if ($activeAdmins <= 1) {
                    throw new RuntimeException('Keep at least one active administrator account.');
                }
            }

            $updateStmt = mysqli_prepare(
                $conn,
                'UPDATE users SET full_name = ?, email = ?, role = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND deleted_at IS NULL'
            );
            mysqli_stmt_bind_param($updateStmt, 'sssii', $fullName, $email, $role, $isActive, $userId);
            mysqli_stmt_execute($updateStmt);
            mysqli_stmt_close($updateStmt);

            mysqli_commit($conn);
            header('Location: admin-users.php?updated=1');
            exit;
        } catch (RuntimeException $exception) {
            mysqli_rollback($conn);
            $message = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            $message = 'Could not save the user. The email may already be in use.';
        }
    }
}

$usersResult = mysqli_query(
    $conn,
    'SELECT id, full_name, email, role, is_active, created_at
     FROM users
     WHERE deleted_at IS NULL
     ORDER BY id DESC'
);
if (!$usersResult) {
    http_response_code(500);
    exit('Could not load users.');
}
$users = mysqli_fetch_all($usersResult, MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0d12">
    <title>Manage users — Playforge</title>
    <link rel="stylesheet" href="css/output2.css">
</head>

<body class="min-h-screen bg-[#0b0d12] text-slate-100 antialiased">
    <header class="border-b border-white/[0.07] bg-[#0b0d12]/95">
        <nav class="mx-auto flex h-[72px] max-w-[1440px] items-center justify-between px-4 sm:px-7 lg:px-10">
            <a href="admin.php" class="flex items-center gap-3" aria-label="Admin dashboard">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-500 text-white">P</span>
                <span class="text-lg font-bold tracking-tight">playforge<span class="text-violet-400">.</span></span>
            </a>
            <div class="flex items-center gap-3">
                <a href="admin.php" class="text-xs font-medium text-slate-300 hover:text-white">Admin dashboard</a>
                <a href="profile.php" class="text-xs font-medium text-slate-300 hover:text-white">Profile</a>
                <a href="logout.php" class="text-xs font-medium text-slate-400 hover:text-white">Log out</a>
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-[1440px] px-4 pb-14 pt-8 sm:px-7 sm:pt-10 lg:px-10">
        <section class="mb-7">
            <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-violet-300">Store management</p>
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">Manage users<span class="text-violet-400">.</span></h1>
            <p class="mt-2 text-sm text-slate-400">Edit account names, email addresses, roles, and active status.</p>
        </section>

        <?php if (!empty($_GET['updated'])): ?>
        <div data-auto-dismiss="5000" role="status" aria-live="polite" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 shadow-lg shadow-emerald-950/10">
            <span>User details saved.</span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-emerald-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php elseif ($message !== ''): ?>
        <div data-auto-dismiss="9000" role="alert" aria-live="assertive" class="mb-5 flex items-center justify-between gap-4 rounded-xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 shadow-lg shadow-rose-950/10">
            <span><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></span><button type="button" data-dismiss aria-label="Dismiss notification" class="rounded-md px-2 py-1 text-rose-100/70 hover:bg-white/10 hover:text-white">×</button>
        </div>
        <?php endif; ?>

        <section class="overflow-hidden rounded-2xl border border-white/[0.07] bg-[#11141b]">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-left text-sm">
                    <thead class="bg-white/[0.02] text-[10px] uppercase tracking-[0.14em] text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Account</th>
                            <th class="px-5 py-3 font-semibold">Full name</th>
                            <th class="px-5 py-3 font-semibold">Email</th>
                            <th class="px-5 py-3 font-semibold">Role</th>
                            <th class="px-5 py-3 font-semibold">Active</th>
                            <th class="px-5 py-3 font-semibold">Save</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.06]">
                        <?php foreach ($users as $user): ?>
                        <?php
                        $userId = (int) $user['id'];
                        $isCurrentAdmin = $userId === $currentAdminId;
                        $formId = 'edit-user-' . $userId;
                        ?>
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-400">#<?= $userId ?><?= $isCurrentAdmin ? ' (you)' : '' ?></td>
                            <td class="px-5 py-4">
                                <input form="<?= $formId ?>" name="full_name" maxlength="120" required value="<?= htmlspecialchars((string) ($user['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="w-44 rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </td>
                            <td class="px-5 py-4">
                                <input form="<?= $formId ?>" type="email" name="email" maxlength="191" required value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" class="w-56 rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                            </td>
                            <td class="px-5 py-4">
                                <select form="<?= $formId ?>" name="role" <?= $isCurrentAdmin ? 'disabled' : '' ?> class="rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                                    <?php foreach (['customer', 'seller', 'admin'] as $roleOption): ?>
                                    <option value="<?= $roleOption ?>" <?= $user['role'] === $roleOption ? 'selected' : '' ?>><?= ucfirst($roleOption) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($isCurrentAdmin): ?><input form="<?= $formId ?>" type="hidden" name="role" value="admin"><?php endif; ?>
                            </td>
                            <td class="px-5 py-4">
                                <select form="<?= $formId ?>" name="is_active" <?= $isCurrentAdmin ? 'disabled' : '' ?> class="rounded-lg border border-white/10 bg-[#0b0d12] px-3 py-2 text-sm text-white">
                                    <option value="1" <?= (int) $user['is_active'] === 1 ? 'selected' : '' ?>>Active</option>
                                    <option value="0" <?= (int) $user['is_active'] === 0 ? 'selected' : '' ?>>Inactive</option>
                                </select>
                                <?php if ($isCurrentAdmin): ?><input form="<?= $formId ?>" type="hidden" name="is_active" value="1"><?php endif; ?>
                            </td>
                            <td class="px-5 py-4">
                                <form id="<?= $formId ?>" method="POST" action="admin-users.php" class="flex items-center gap-2">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="user_id" value="<?= $userId ?>">
                                    <button type="submit" class="rounded-lg bg-violet-500 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-600">Save</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$users): ?>
                        <tr><td colspan="6" class="px-5 py-10 text-center text-sm text-slate-500">No user accounts found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="js/auto-dismiss.js" defer></script>
</body>

</html>
