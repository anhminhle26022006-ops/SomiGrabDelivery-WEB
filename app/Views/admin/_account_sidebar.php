<?php
declare(strict_types=1);
require_once __DIR__ . '/_entry.php';

return static function (string $active): void {
?>
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-brand">
                <h1>SOMI <span>DELIVERY</span></h1>
            </div>
            <div class="sidebar-category">ADMIN CONSOLE</div>
            <a href="?page=admin&amp;view=backend" class="menu-item">Quản trị dữ liệu</a>
            <nav class="sidebar-menu">
    <a href="?page=admin&amp;view=index" class="menu-item">
        <i class="fa-solid fa-house"></i> Dashboard
    </a>
    <a href="?page=admin&amp;view=users" class="menu-item<?= $active === 'users' ? ' active' : '' ?>">
        <i class="fa-solid fa-user-group"></i> Users
    </a>
    <a href="?page=admin&amp;view=customers" class="menu-item<?= $active === 'customers' ? ' active' : '' ?>">
        <i class="fa-solid fa-users"></i> Customers
    </a>
    <a href="?page=admin&amp;view=shippers" class="menu-item<?= $active === 'shippers' ? ' active' : '' ?>">
        <i class="fa-solid fa-motorcycle"></i> Shippers
    </a>
    <a href="?page=admin&amp;view=orders" class="menu-item">
        <i class="fa-solid fa-file-lines"></i> Orders
    </a>
    <a href="?page=admin&amp;view=complaints" class="menu-item">
        <i class="fa-solid fa-triangle-exclamation"></i> Complaints <span class="badge red">4</span>
    </a>
    <a href="?page=admin&amp;view=disputes" class="menu-item">
        <i class="fa-solid fa-scale-balanced"></i> Disputes
    </a>
    <a href="?page=admin&amp;view=payments" class="menu-item">
        <i class="fa-solid fa-wallet"></i> Payments
    </a>
    <a href="?page=admin&amp;view=reviews" class="menu-item">
        <i class="fa-regular fa-star"></i> Reviews
    </a>
    <a href="?page=admin&amp;view=notifications" class="menu-item">
        <i class="fa-regular fa-bell"></i> Notifications <span class="badge gray">3</span>
    </a>
    <a href="?page=admin&amp;view=audit-logs" class="menu-item">
        <i class="fa-solid fa-chart-line"></i> Audit Logs
    </a>
</nav>
            <div class="sidebar-footer">
                <a href="#" class="menu-item logout" data-signout>
                    <i class="fa-solid fa-right-from-bracket"></i> Log out
                </a>
            </div>
        </aside>
<?php
};
