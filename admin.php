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
            <p class="text-xs text-slate-500"><span
                    class="mr-2 inline-block h-2 w-2 rounded-full bg-emerald-400"></span>Demo data · Updated just now
            </p>
        </section>

        <section aria-label="Store summary" class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Gross sales</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-violet-500/10 text-violet-300"
                        aria-hidden="true">＄</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight">$24,680</p>
                <p class="mt-1 text-xs text-emerald-400">↑ 12.8% <span class="text-slate-500">vs. last month</span></p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Orders</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-sky-400/10 text-sky-300"
                        aria-hidden="true">▤</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight">1,284</p>
                <p class="mt-1 text-xs text-emerald-400">↑ 8.2% <span class="text-slate-500">vs. last month</span></p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Catalog games</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-amber-400/10 text-amber-300"
                        aria-hidden="true">✦</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight">48</p>
                <p class="mt-1 text-xs text-slate-500">Across 8 categories</p>
            </article>
            <article class="rounded-xl border border-white/[0.07] bg-[#11141b] p-5">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-400">Customers</p><span
                        class="grid h-9 w-9 place-items-center rounded-lg bg-rose-400/10 text-rose-300"
                        aria-hidden="true">♙</span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight">9,642</p>
                <p class="mt-1 text-xs text-emerald-400">↑ 5.4% <span class="text-slate-500">vs. last month</span></p>
            </article>
        </section>

        <section aria-labelledby="orders-heading"
            class="overflow-hidden rounded-2xl border border-white/[0.07] bg-[#11141b]">
            <div
                class="flex flex-col gap-4 border-b border-white/[0.07] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 id="orders-heading" class="text-lg font-semibold tracking-tight">Recent orders</h2>
                    <p class="mt-1 text-xs text-slate-500">A sample of the latest storefront activity</p>
                </div>
                <label
                    class="flex h-10 items-center gap-2 rounded-lg border border-white/[0.09] bg-[#0b0d12] px-3 text-slate-500 focus-within:border-violet-400/60">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-4 w-4">
                        <circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.7" />
                        <path d="m16 16 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                    </svg>
                    <span class="sr-only">Filter sample orders</span><input id="order-search" type="search"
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
                            <th class="px-6 py-3 text-right font-semibold">Total</th>
                        </tr>
                    </thead>
                    <tbody id="orders-table" class="divide-y divide-white/[0.06]">
                        <tr class="order-row">
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#PF-2084</td>
                            <td class="px-6 py-4 text-slate-300">Maya Chen</td>
                            <td class="px-6 py-4 text-slate-400">Ashenfall</td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500">Nov 25, 2026</td>
                            <td class="px-6 py-4"><span
                                    class="rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-semibold text-emerald-300">Completed</span>
                            </td>
                            <td class="px-6 py-4 text-right font-medium">$39.99</td>
                        </tr>
                        <tr class="order-row">
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#PF-2083</td>
                            <td class="px-6 py-4 text-slate-300">Oliver James</td>
                            <td class="px-6 py-4 text-slate-400">Neon Drift</td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500">Nov 25, 2026</td>
                            <td class="px-6 py-4"><span
                                    class="rounded-full bg-amber-400/10 px-2.5 py-1 text-[10px] font-semibold text-amber-200">Processing</span>
                            </td>
                            <td class="px-6 py-4 text-right font-medium">$14.99</td>
                        </tr>
                        <tr class="order-row">
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#PF-2082</td>
                            <td class="px-6 py-4 text-slate-300">Amara Okafor</td>
                            <td class="px-6 py-4 text-slate-400">Verdant Vale</td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500">Nov 24, 2026</td>
                            <td class="px-6 py-4"><span
                                    class="rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-semibold text-emerald-300">Completed</span>
                            </td>
                            <td class="px-6 py-4 text-right font-medium">$18.99</td>
                        </tr>
                        <tr class="order-row">
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#PF-2081</td>
                            <td class="px-6 py-4 text-slate-300">Lucas Martin</td>
                            <td class="px-6 py-4 text-slate-400">Riftbound</td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500">Nov 24, 2026</td>
                            <td class="px-6 py-4"><span
                                    class="rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-semibold text-emerald-300">Completed</span>
                            </td>
                            <td class="px-6 py-4 text-right font-medium">$29.99</td>
                        </tr>
                        <tr class="order-row">
                            <td class="whitespace-nowrap px-6 py-4 font-medium text-violet-200">#PF-2080</td>
                            <td class="px-6 py-4 text-slate-300">Sofia Alvarez</td>
                            <td class="px-6 py-4 text-slate-400">ECHOES OF ORBIT</td>
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500">Nov 23, 2026</td>
                            <td class="px-6 py-4"><span
                                    class="rounded-full bg-rose-400/10 px-2.5 py-1 text-[10px] font-semibold text-rose-300">Refunded</span>
                            </td>
                            <td class="px-6 py-4 text-right font-medium">$24.50</td>
                        </tr>
                    </tbody>
                </table>
                <p id="empty-state" class="hidden px-6 py-10 text-center text-sm text-slate-500">No sample orders match
                    that filter.</p>
            </div>
            <div
                class="flex items-center justify-between border-t border-white/[0.07] px-6 py-4 text-xs text-slate-500">
                <span>Showing 5 sample orders</span><button type="button" id="reset-filter"
                    class="font-medium text-violet-300 transition hover:text-violet-200">Reset filter</button>
            </div>
        </section>
        <p class="mt-5 text-center text-[11px] text-slate-600">Playforge admin preview · All figures and orders shown
            are sample data.</p>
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
</body>

</html>