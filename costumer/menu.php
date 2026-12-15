<?php
    if (session_status() === PHP_SESSION_NONE) {
    session_start();
    } 

    require __DIR__ . '/../db/pastil_db.php';

    // Submission token for idempotent checkout — initialized before render, read by script.js
    if (empty($_SESSION['submission_token'])) {
        $_SESSION['submission_token'] = bin2hex(random_bytes(32));
    }

    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY display_order, id')->fetchAll();

    $products = $pdo->query("   SELECT  p.id, p.name, c.name AS category, p.price, 
                                        p.is_available, p.image, p.description, p.category_id,
                                        p.is_best_seller, p.is_daily_promo
                                FROM products p
                                LEFT JOIN categories c ON c.id = p.category_id
                                ORDER BY p.id DESC
                            ")->fetchAll();

    // Menu search
    $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
    $shown = $products;
    if ($q !== '') {
        $shown = array_values(array_filter($products, function ($p) use ($q) {
            foreach ([$p['name'], $p['description'], $p['category']] as $field) {
                if (mb_stripos((string)$field, $q) !== false) return true;
            }
            return false;
        }));
    }

    // Add from Home
    $reorder = null;
    $add_id = filter_input(INPUT_GET, 'add', FILTER_VALIDATE_INT);
    if ($add_id) {
        $reorder = ['items' => [], 'skipped' => 1, 'note' => 'That item is not available right now.'];
        foreach ($products as $row) {
            if ((int)$row['id'] === $add_id && $row['is_available']) {
                $reorder = ['items' => [['id' => (string)$row['id'], 'name' => $row['name'],
                                         'price' => (float)$row['price'], 'qty' => 1]], 'skipped' => 0];
            }
        }
    }

    // Order again
    $reorder_id = filter_input(INPUT_GET, 'reorder', FILTER_VALIDATE_INT);
    if ($reorder_id && !empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare('SELECT i.quantity, p.id, p.name, p.price, p.is_available
                               FROM order_items i
                               JOIN orders o ON o.id = i.order_id
                               LEFT JOIN products p ON p.id = i.product_id
                               WHERE o.id = ? AND o.user_id = ?');
        $stmt->execute([$reorder_id, $_SESSION['user_id']]);
        if ($rows = $stmt->fetchAll()) {
            $reorder = ['items' => [], 'skipped' => 0];
            foreach ($rows as $row) {
                if ($row['id'] === null || !$row['is_available']) {
                    $reorder['skipped']++;
                    continue;
                }
                $reorder['items'][] = ['id' => (string)$row['id'], 'name' => $row['name'],
                                       'price' => (float)$row['price'], 'qty' => min(99, (int)$row['quantity'])];
            }
        }
    }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Page metadata -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet | Menu and Order</title>

    <!-- External fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alegreya:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&icon_names=search" />

    <!-- Bootstrap framework and page scripts -->
    <script src="../assets/bootstrap/bootstrap.min.js"></script>
    <script src="../assets/js/script.js" defer></script>
    <link rel="stylesheet" href="../assets/styles/bootstrap-custom-prefixed.css">

    <!-- Shared site styles -->
    <link rel="stylesheet" href="../assets/styles/style.css">

   
</head>
<body id="top">
    
    <!-- Site header and responsive navigation -->
    <?php include '../include/header-costumer.php';?> 

    <!-- Menu page content -->
    <main>

        <!-- Page title and ordering prompt -->
        <section class="bg-warning py-4">
            <div class="container">
                <div class="row">
                    <h1 class="text-primary fw-bold">Menu & Order</h1>
                    <p class="text-primary">Order now and pick it up when it suits you.</p>
                </div>
            </div>
        </section>

        <!-- Product categories, cards, and order form -->
        <section class="py-5">
            <div class="container">
                <div class="row g-4 align-items-start">
                    <div class="col-12 col-lg-8">
                        <?php if ($q !== ''): ?>
                            <p class="mb-3" role="status">
                                <?= count($shown) ?> <?= count($shown) === 1 ? 'result' : 'results' ?> for
                                <strong>“<?= htmlspecialchars($q) ?>”</strong>
                                <a href="menu.php" class="text-danger text-decoration-underline ms-2">Clear search</a>
                            </p>
                        <?php endif; ?>

                        <!-- Category filter -->
                        <fieldset class="mb-3">
                            <legend class="visually-hidden">Filter menu by category</legend>
                            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Menu categories">
                                <input class="btn-check" type="radio" name="menu-category" id="category-all" value="all" autocomplete="off" checked>
                                <label class="btn greenbutton-filter rounded-pill px-3 fw-bold" for="category-all">All</label>

                                <input class="btn-check" type="radio" name="menu-category" id="category-pastil" value="pastil" autocomplete="off">
                                <label class="btn greenbutton-filter rounded-pill px-3 fw-bold" for="category-pastil">Pastil</label>

                                <input class="btn-check" type="radio" name="menu-category" id="category-bundles" value="bundles" autocomplete="off">
                                <label class="btn greenbutton-filter rounded-pill px-3 fw-bold" for="category-bundles">Bundles</label>

                                <input class="btn-check" type="radio" name="menu-category" id="category-drinks" value="drinks" autocomplete="off">
                                <label class="btn greenbutton-filter rounded-pill px-3 fw-bold" for="category-drinks">Drinks</label>

                                <input class="btn-check" type="radio" name="menu-category" id="category-add-ons" value="add-ons" autocomplete="off">
                                <label class="btn greenbutton-filter rounded-pill px-3 fw-bold" for="category-add-ons">Add-ons</label>
                            </div>
                        </fieldset>
                        <!-- Product list -->
                        <div class="row g-3" id="menu-items">
                            <?php foreach ($shown as $product): ?>
                                <div class="menu-item col-12 col-md-6" data-category="<?= htmlspecialchars(strtolower($product['category'])) ?>">
                                    <article class="card occupied h-100">
                                        <img class="card-img-top rounded-3 menu" src="<?= htmlspecialchars($product['image'])?>" alt="Pastil meal">
                                        <div class="card-body p-0 pt-2">
                                            <?php if ($product['is_best_seller'] === 1): ?>
                                                <span class="badge bg-secondary text-dark rounded py-1">● Best Seller</span>
                                            <?php elseif ($product['is_daily_promo'] === 1): ?>
                                                <span class="badge bg-warning text-white rounded py-1 px-2 mb-2">■ Daily promo</span>
                                            <?php endif; ?>
                                            <h2 data-id="<?= $product['id']?>" class="card-title fw-bold mt-2">
                                                <?= htmlspecialchars($product['name']) ?>
                                            </h2>
                                            <p class="card-text text-grey"><?= htmlspecialchars($product['description']) ?></p>
                                        </div>
                                        <div class="pricerow d-flex justify-content-between align-items-center px-3 my-2">
                                            <p class="fw-bold m-0">₱<?= number_format((float)$product['price'], 2) ?></p>
                                            <?php if ($product['is_available']): ?>
                                                <button type="button" class="greenbutton add btn fw-bold px-3 py-2 rounded-5">Add</button>
                                            <?php else: ?>
                                                <button type="button" class="greenbutton btn fw-bold px-3 py-2 rounded-5" disabled>Sold out</button>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($q !== '' && !$shown): ?>
                                <p class="col-12 text-center text-grey py-3" role="status">
                                    No items match “<?= htmlspecialchars($q) ?>”. Try another word, or <a href="menu.php" class="text-danger text-decoration-underline">see the full menu</a>.
                                </p>
                            <?php endif; ?>
                            <p id="menu-empty-state" class="col-12 text-center text-grey py-3" role="status" aria-live="polite" hidden>
                                No items are available in this category yet.
                            </p>
                        </div>
                    </div>

                    <!-- Order form -->
                    <aside class="col-12 col-lg-4 order-panel" aria-labelledby="order-heading">
                        <form class="card order-form p-3 p-md-4" action="#">
                            <h2 id="order-heading" class="order-title fw-bold mb-3">Your order</h2>
                            <section class="order-summary mb-3" aria-label="Order items">
                                <p class="text-grey mb-0">No items yet.</p>   
                            </section>   
                            <!-- Service type -->
                            <fieldset class="mb-3">
                                <legend class="h6 fw-bold">Service</legend>
                                <div class="d-flex flex-wrap gap-2">
                                    <div>
                                        <input class="btn-check" type="radio" name="service" id="service-takeout" value="takeout" checked>
                                        <label for="service-takeout" class="btn service-choice px-3 rounded-pill">Take-out</label>
                                    </div>
                                    <div>
                                        <input class="btn-check" type="radio" name="service" id="service-dine-in" value="dine-in">
                                        <label for="service-dine-in" class="btn service-choice px-3 rounded-pill">Dine-in</label>
                                    </div>
                                </div>
                            </fieldset>
                            <!-- Customer contact and pickup information -->
                            <div class="mb-3">
                                <label for="name" class="form-label fw-bold">Name</label>
                                <input class="form-control" type="text" id="name" name="name" placeholder="Your name" autocomplete="name" required>
                            </div>
                            <div class="mb-3">
                                <label for="mobile-num" class="form-label fw-bold">Mobile number</label>
                                <input class="form-control" type="tel" id="mobile-num" name="mobile" placeholder="09XX XXX XXXX" autocomplete="tel" required>
                            </div>
                            <div class="mb-3">
                                <label for="pick-up-time" class="form-label fw-bold" id="time-label">Pick-up time</label>
                                <input class="form-control" type="time" id="pick-up-time" name="pickup-time" value="12:30" required>
                            </div>
                            <!-- Dine-in only -->
                            <div class="mb-3" id="guests-field" hidden>
                                <label for="guests" class="form-label fw-bold">Number of guests</label>
                                <input class="form-control" type="number" id="guests" name="guests" min="1" max="20" value="2" inputmode="numeric">
                                <div class="form-text">We will set a table for your group at your arrival time.</div>
                            </div>
                            <div class="order-total d-flex justify-content-between align-items-center mb-3">
                                <span>Total</span>
                                <span>₱0.00</span>
                            </div>
                            <button type="button" class="btn redbutton place-order-btn rounded-pill w-100 mb-3">Place order</button>   
                            <p class="delivery-apps-copy text-grey mb-3">Prefer delivery? Our partner, Delive Ren, delivers. Arrange it through our Facebook page.</p>
                            <a href="delivery-apps.php" class="btn greenbutton vfmenu delivery-apps-link rounded-pill w-100 text-decoration-none">How to get delivery</a>
                        </form>
                    </aside>
                </div>
            </div>
        </section>
    </main>

    <script type="application/json" id="order-config"><?= json_encode(['submission_token' => $_SESSION['submission_token'] ?? ''], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

    <?php if ($reorder): ?>
        <script type="application/json" id="reorder-data"><?= json_encode($reorder, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <?php endif; ?>

    <!-- Site footer -->
    <!-- Order bar (phones and tablets) -->
    <a href="#order-heading" class="order-bar d-lg-none" hidden>
        <span class="order-bar-count"></span>
        <span class="order-bar-total"></span>
        <span class="order-bar-action">View order</span>
    </a>

    <?php include '../include/footer-costumer.php'; ?>

   <!-- =========================================== -->

</body>
</html>