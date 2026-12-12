<?php
$sidebar_current = $active_page ?? basename($_SERVER['PHP_SELF']);
$unread_messages = isset($pdo)
    ? (int)$pdo->query('SELECT COUNT(*) FROM messages WHERE is_read = 0')->fetchColumn()
    : 0;
$open_orders = isset($pdo)
    ? (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('awaiting_confirmation', 'confirmed', 'preparing')")->fetchColumn()
    : 0;
$nav_counts = ['Orders' => $open_orders, 'Messages' => $unread_messages];

$nav_items = [
    ['file' => 'admin-dashboard.php', 'icon' => '', 'label' => 'Dashboard'],
    ['file' => 'admin-orders.php',    'icon' => '', 'label' => 'Orders'],
    ['file' => 'admin-customers.php', 'icon' => '', 'label' => 'Customers'],
    ['file' => 'admin-messages.php',  'icon' => '', 'label' => 'Messages'],
    ['file' => 'admin-products.php',  'icon' => '', 'label' => 'Products'],
    ['file' => 'admin-gallery.php',   'icon' => '', 'label' => 'Gallery'],
];

function render_sidebar_inner($sidebar_current, $nav_items, $nav_counts) { ?>
    
    <!-- Brand -->
    <a href="admin-dashboard.php" class="sidebar-brand mb-2 ">
        <img src="../assets/images/logo2.jpg" alt="Logo" class="rounded-circle">
        <span class="sidebar-brand-name">Pastil sa Daet</span>
    </a>
    <div class="mb-4">
        <span class="admin-badge-pill">Admin dashboard</span>
    </div>

    <!-- Nav -->
    <ul class="list-unstyled d-flex flex-column gap-1 flex-grow-1 mb-0">
        <?php foreach ($nav_items as $item):
            $active = ($sidebar_current === $item['file']);
        ?>
        <li>
            <a href="<?= $item['file'] ?>"
               class="sidebar-nav-link <?= $active ? 'active' : '' ?>">
                <div class="d-flex align-items-center gap-2">
                    <span class="nav-icon"><?= $item['icon'] ?></span>
                    <span><?= $item['label'] ?></span>
                </div>
                <?php if (!empty($nav_counts[$item['label']])): ?>
                    <span class="nav-counter"><?= $nav_counts[$item['label']] ?></span>
                <?php endif; ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>

    <hr class="sidebar-divider">

    <!-- User row -->
    <div class="sidebar-user d-flex align-items-center gap-2">
        <div class="user-avatar-circle">A</div>
        <div class="d-flex flex-column overflow-hidden">
            <span class="user-name">Admin</span>
            <a href="../include/logout.php" class="user-logout-link">Sign out</a>
        </div>
    </div>
<?php } ?>

<aside class="admin-sidebar d-none d-lg-flex flex-column">
    <?php render_sidebar_inner($sidebar_current, $nav_items, $nav_counts); ?>
</aside>

<div class="offcanvas offcanvas-start admin-offcanvas d-flex flex-column p-3"
     tabindex="-1"
     id="mobileSidebar"
     aria-labelledby="mobileSidebarLabel">

    <div class="offcanvas-header align-items-start pb-0 px-0">
        <span id="mobileSidebarLabel" class="visually-hidden">Navigation</span>
        <button type="button"
                class="btn-close btn-close-white ms-auto mt-1"
                data-bs-dismiss="offcanvas"
                aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-0 pt-1">
        <?php render_sidebar_inner($sidebar_current, $nav_items, $nav_counts); ?>
    </div>
</div>
<script src="../assets/js/admin-search.js" defer></script>
<script src="../assets/js/admin-filter.js" defer></script>