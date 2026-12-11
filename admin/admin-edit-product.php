<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';

$active_page = 'admin-products.php';

$id   = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: admin-products.php');
    exit;
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY display_order, id')->fetchAll();
$error_msg  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }

    $name   = trim($_POST['name'] ?? '');
    $cat_id = (int)($_POST['category_id'] ?? 0);
    $price  = (float)($_POST['price'] ?? 0);
    $desc   = trim($_POST['description'] ?? '');
    $avail  = isset($_POST['is_available']) ? 1 : 0;
    $label  = $_POST['label'] ?? '';
    $best   = $label === 'best_seller' ? 1 : 0;
    $promo  = $label === 'daily_promo' ? 1 : 0;
    $image  = $product['image'];
    $favorite = isset($_POST['is_favorite']) ? 1 : 0;

    $others = $pdo->prepare('SELECT COUNT(*) FROM products WHERE is_favorite = 1 AND id <> ?');
    $others->execute([$id]);
    $fav_full = $favorite && (int)$others->fetchColumn() >= 3;

    if (!$name || !$cat_id || $price <= 0) {
        $error_msg = 'Please fill in all required fields (name, category, price).';
    } elseif ($fav_full) {
        $error_msg = 'Customer favorites already has 3 products. Turn it off on one of them first.';
    } elseif (!empty($_FILES['photo']['name'])) {
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $ok  = $_FILES['photo']['error'] === UPLOAD_ERR_OK
            && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)
            && getimagesize($_FILES['photo']['tmp_name']) !== false;

        if ($ok) {
            $dir = __DIR__ . '/../assets/images/products/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $ok = move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $fname);
            if ($ok) $image = '../assets/images/products/' . $fname;
        }

        if (!$ok) {
            $error_msg = 'The photo could not be uploaded. Use a smaller JPG, PNG or WEBP image.';
        }
    }

    if (!$error_msg) {
        $pdo->prepare('UPDATE products
                       SET name = ?, category_id = ?, description = ?, price = ?, image = ?,
                           is_available = ?, is_best_seller = ?, is_daily_promo = ?, is_favorite = ?
                       WHERE id = ?')
            ->execute([$name, $cat_id, $desc, $price, $image, $avail, $best, $promo, $favorite, $id]);
        header('Location: admin-products.php?updated=1');
        exit;
    }


    $product = array_merge($product, [
        'name' => $name, 'category_id' => $cat_id, 'price' => $price, 'description' => $desc,
        'is_available' => $avail, 'is_best_seller' => $best, 'is_daily_promo' => $promo,
        'is_favorite' => $favorite,
    ]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Edit product</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/styles/admin.css?v=<?= time() ?>">
</head>
<body class="d-flex">

<?php include '../include/aside.php'; ?>

<div class="admin-main overflow-hidden">
    <header class="admin-topbar d-flex align-items-center gap-3">
        <button class="sidebar-toggler d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Open menu">
            <span></span><span></span><span></span>
        </button>
        <div>
            <h1 class="admin-page-title">Edit product</h1>
            <p class="admin-page-subtitle">Update details, price and availability</p>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <div class="admin-search-wrap d-none d-sm-block">
                <input type="text" class="admin-search-input" placeholder="Search...">
            </div>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 p-3 p-md-4">
        <a href="admin-products.php" class="btn-outline-pill btn-pill-sm d-inline-flex align-items-center mb-3">&larr; Back to products</a>

        <?php if ($error_msg): ?>
        <div class="alert border-0 rounded-3 mb-3 flash-error edit-card"><?= htmlspecialchars($error_msg) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="admin-card edit-card">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <div class="form-label fw-semibold label-sm">Product photo</div>
                    <img id="photoPreview" class="photo-current"
                         src="<?= htmlspecialchars($product['image'] ?: '../assets/images/photoplaceholder.png') ?>"
                         alt="<?= htmlspecialchars($product['name']) ?>">
                    <label class="btn-outline-pill btn-pill-sm d-inline-flex align-items-center mt-2">
                        Replace photo
                        <input type="file" name="photo" id="photoInput" class="visually-hidden" accept=".jpg,.jpeg,.png,.webp">
                    </label>
                </div>

                <div class="col-12 col-md-8">
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm" for="name">Product name *</label>
                        <input type="text" name="name" id="name" class="form-control" maxlength="100" required
                               value="<?= htmlspecialchars($product['name']) ?>">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label fw-semibold label-sm" for="category">Category *</label>
                            <select name="category_id" id="category" class="form-select" required>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id'] === (int)$product['category_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label fw-semibold label-sm" for="price">Price (&#8369;) *</label>
                            <input type="number" name="price" id="price" class="form-control" step="0.01" min="0.01" required
                                   value="<?= number_format((float)$product['price'], 2, '.', '') ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm" for="description">Description</label>
                        <textarea name="description" id="description" class="form-control" rows="3"
                                  placeholder="Our signature dish and best seller."><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm" for="label">Menu label</label>
                        <select name="label" id="label" class="form-select">
                            <option value="">None</option>
                            <option value="best_seller" <?= $product['is_best_seller'] ? 'selected' : '' ?>>Best seller</option>
                            <option value="daily_promo" <?= !$product['is_best_seller'] && $product['is_daily_promo'] ? 'selected' : '' ?>>Daily promo</option>
                        </select>
                    </div>

                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div>
                            <span class="fw-semibold label-sm">Show in Customer favorites</span>
                            <div class="hint-text">Home page, up to 3 products</div>
                        </div>
                        <label class="switch">
                            <input type="checkbox" name="is_favorite" aria-label="Show in Customer favorites" <?= !empty($product['is_favorite']) ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="fw-semibold label-sm">Available for ordering</span>
                        <label class="switch">
                            <input type="checkbox" name="is_available" aria-label="Available for ordering" <?= $product['is_available'] ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn-brand-red btn-gradient-red">Save changes</button>
                        <a href="admin-products.php" class="btn-outline-pill btn-pill-sm">Cancel</a>
                        <button type="submit" form="deleteForm" class="btn-outline-pill btn-pill-sm">Delete product</button>
                    </div>
                </div>
            </div>
        </form>

        <form method="POST" action="admin-products.php" id="deleteForm"
              onsubmit="return confirm('Delete this product? This cannot be undone.')">
            <input type="hidden" name="delete_id" value="<?= (int)$product['id'] ?>">
            <?= csrf_field() ?>
        </form>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('photoInput').addEventListener('change', function () {
    if (this.files[0]) {
        document.getElementById('photoPreview').src = URL.createObjectURL(this.files[0]);
    }
});
</script>
</body>
</html>
