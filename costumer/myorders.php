<?php
    // My Orders
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    header('Cache-Control: no-store');

    $user_id = $_SESSION['user_id'] ?? null;
    $orders  = [];

    if ($user_id) {
        require __DIR__ . '/../db/pastil_db.php';

        $stmt = $pdo->prepare('SELECT id, order_number, customer_name, customer_phone, service_type, pickup_time,
                                      total_amount, status, UNIX_TIMESTAMP(created_at) AS placed
                               FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC');
        $stmt->execute([$user_id]);
        foreach ($stmt->fetchAll() as $order) {
            $orders[$order['id']] = $order + ['items' => []];
        }

        $stmt = $pdo->prepare('SELECT i.order_id, i.item_name, i.quantity, i.unit_price, i.subtotal
                               FROM order_items i JOIN orders o ON o.id = i.order_id
                               WHERE o.user_id = ? ORDER BY i.id');
        $stmt->execute([$user_id]);
        foreach ($stmt->fetchAll() as $item) {
            if (isset($orders[$item['order_id']])) {
                $orders[$item['order_id']]['items'][] = $item;
            }
        }
    }

    require __DIR__ . '/../include/order-helpers.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Page metadata -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet | My Orders</title>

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

    <?php include '../include/header-costumer.php';?>

    <main class="my-orders-page">

        <section class="bg-warning py-4">
            <div class="container">
                <div class="row">
                    <h1 class="text-primary fw-bold">My Orders</h1>
                    <p class="text-primary">Track your orders and see what you ordered.</p>
                </div>
            </div>
        </section>

        <section class="py-4">
            <div class="container">
            <?php if (!$user_id): ?>
                <div class="card text-center p-4">
                    <h2 class="h5 fw-bold">Sign in to see your orders</h2>
                    <p class="text-grey">Orders you place while signed in will appear here.</p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="sign-in.php" class="btn greenbutton vfmenu rounded-pill px-4">Sign in</a>
                        <a href="menu.php" class="btn greenbutton rounded-pill px-4">View the menu</a>
                    </div>
                </div>
            <?php elseif (!$orders): ?>
                <div class="card text-center p-4">
                    <h2 class="h5 fw-bold">No orders yet</h2>
                    <p class="text-grey">Orders you place while signed in will appear here.</p>
                    <div><a href="menu.php" class="btn greenbutton vfmenu rounded-pill px-4">Start ordering</a></div>
                </div>
            <?php else: ?>
                <fieldset class="mb-3">
                    <legend class="visually-hidden">Filter orders by status</legend>
                    <div class="d-flex flex-wrap gap-2" role="group" aria-label="Order status filters">
                        <?php foreach (['all' => 'All'] + $statuses as $value => $label): ?>
                            <input class="btn-check" type="radio" name="order-status" id="orders-<?= $value ?>" value="<?= $value ?>" autocomplete="off" <?= $value === 'all' ? 'checked' : '' ?>>
                            <label class="btn greenbutton-filter rounded-pill px-3 fw-bold" for="orders-<?= $value ?>"><?= $label ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="row g-3" id="order-list">
                <?php foreach ($orders as $order):
                    $status = $order['status'];
                    $active = in_array($status, ['new', 'awaiting_confirmation', 'confirmed', 'preparing', 'ready_for_pickup'], true);
                    $order_statuses = for_service($statuses, $order['service_type']);
                    $order_steps    = for_service($steps, $order['service_type']);
                ?>
                    <div class="order-record col-12" data-order-status="<?= e($status) ?>">
                        <article class="card">
                            <div class="card-body p-3 p-md-4">
                                <div class="d-flex justify-content-between align-items-start gap-3 pb-3 border-bottom">
                                    <div>
                                        <h2 class="h5 fw-bold mb-1">Order #<?= e($order['order_number']) ?></h2>
                                        <p class="text-grey small mb-0"><?= e(placed_label((int)$order['placed'])) ?></p>
                                    </div>
                                    <span class="badge rounded-pill <?= $active ? 'bg-secondary' : 'bg-body-secondary' ?> text-dark"><?= e($order_statuses[$status] ?? $status) ?></span>
                                </div>

                                <div class="row g-3 py-3">
                                    <div class="col-6 col-lg-4">
                                        <span class="d-block text-grey small">Items</span>
                                        <?php foreach ($order['items'] as $item): ?>
                                            <span class="d-block"><?= e($item['item_name']) ?> × <?= (int)$item['quantity'] ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="col-6 col-lg-2">
                                        <span class="d-block text-grey small">Service</span>
                                        <span><?= e(ucfirst($order['service_type'])) ?></span>
                                    </div>
                                    <div class="col-6 col-lg-3">
                                        <span class="d-block text-grey small"><?= time_label($order['service_type']) ?></span>
                                        <span><?= e(pickup_label($order['pickup_time'])) ?></span>
                                    </div>
                                    <div class="col-6 col-lg-3">
                                        <span class="d-block text-grey small">Total</span>
                                        <span class="fw-bold"><?= peso($order['total_amount']) ?></span>
                                    </div>
                                </div>

                                <?php if ($active): ?>
                                    <ol class="row g-2 mb-3 p-0 list-unstyled" aria-label="Order progress">
                                        <?php foreach ($order_steps as $step => $label):
                                            $position = array_search($step, array_keys($order_steps), true);
                                            $now      = array_search($status, array_keys($order_steps), true);
                                            $look     = $position === $now ? 'border-dark bg-secondary text-dark fw-bold'
                                                      : ($position < $now ? 'bg-body-secondary' : 'text-grey');
                                        ?>
                                            <li class="col-6 col-lg-3" <?= $position === $now ? 'aria-current="step"' : '' ?>><div class="border rounded p-2 small <?= $look ?>">● <?= $label ?></div></li>
                                        <?php endforeach; ?>
                                    </ol>
                                <?php endif; ?>

                                <details class="mb-3">
                                    <summary class="fw-bold">View details</summary>
                                    <div class="mt-2 border rounded p-3">
                                        <?php foreach ($order['items'] as $item): ?>
                                            <div class="d-flex justify-content-between gap-3">
                                                <span><?= e($item['item_name']) ?>, <?= (int)$item['quantity'] ?> × <?= peso($item['unit_price']) ?></span>
                                                <span class="text-nowrap"><?= peso($item['subtotal']) ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                        <p class="text-grey small mt-2 mb-0">Name: <?= e($order['customer_name']) ?><br>Mobile: <?= e($order['customer_phone']) ?></p>
                                    </div>
                                </details>

                                <a href="order-details.php?id=<?= (int)$order['id'] ?>" class="btn greenbutton vfmenu rounded-pill px-3">Order page</a>
                                <a href="menu.php?reorder=<?= (int)$order['id'] ?>" class="btn greenbutton rounded-pill px-3">Order again</a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
                    <p id="orders-empty-state" class="col-12 text-center text-grey py-3" role="status" aria-live="polite" hidden>
                        No orders are available in this status yet.
                    </p>
                </div>
            <?php endif; ?>
            </div>
        </section>

        <section class="py-3">
            <div class="container">
                <div class="bg-whitegreen rounded p-3 d-flex justify-content-between align-items-center gap-3">
                    <div>
                        <h2 class="h6 fw-bold mb-1">Question about an order?</h2>
                        <p class="text-grey mb-0">Send us a message and we'll get back to you.</p>
                    </div>
                    <a href="contact.php" class="btn greenbutton vfmenu rounded-pill px-3 text-nowrap">Contact us</a>
                </div>
            </div>
        </section>
    </main>

    <!-- Site footer -->
    <?php include '../include/footer-costumer.php'; ?></body>
</html>
