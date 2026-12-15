<?php
    if (session_status() === PHP_SESSION_NONE) session_start();
    header('Cache-Control: no-store');
    require __DIR__ . '/../db/pastil_db.php';
    require __DIR__ . '/../include/order-helpers.php';

    $id    = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $order = $id ? load_order($pdo, $id) : null;
    $back  = empty($_SESSION['user_id']) ? 'menu.php' : 'myorders.php';
    $back_label = empty($_SESSION['user_id']) ? 'Back to menu' : 'Back to My Orders';

    $service   = $order['service_type'] ?? '';
    $statuses  = for_service($statuses, $service);
    $steps     = for_service($steps, $service);
    $status    = $order['status'] ?? '';
    $active    = in_array($status, ['new', 'awaiting_confirmation', 'confirmed', 'preparing', 'ready_for_pickup'], true);
    $step_keys = array_keys($steps);
    $now       = array_search($status, $step_keys, true);   // false for cancelled
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Page metadata -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet | Order Details</title>

    <!-- External fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alegreya:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&icon_names=search" />

    <!-- Bootstrap framework -->
    <script src="../assets/bootstrap/bootstrap.min.js"></script>
    <script src="../assets/js/script.js" defer></script>
    <link rel="stylesheet" href="../assets/styles/bootstrap-custom-prefixed.css">

    <!-- Shared site styles -->
    <link rel="stylesheet" href="../assets/styles/style.css">
</head>
<body id="top">

    <!-- Site header and responsive navigation -->
    <?php include '../include/header-costumer.php'; ?>

    <main>
        <?php if (!$order): ?>
        <section class="py-5">
            <div class="container text-center">
                <h1 class="h3 fw-bold mb-2">Order not found</h1>
                <p class="text-grey mb-4">We couldn't find that order. If it's yours, sign in and open it from My Orders.</p>
                <a href="sign-in.php" class="btn greenbutton vfmenu rounded-pill px-4">Sign in</a>
                <a href="menu.php" class="btn greenbutton rounded-pill px-4">Back to menu</a>
            </div>
        </section>
        <?php else: ?>
        <!-- Page header -->
        <section class="bg-warning py-4">
            <div class="container">
                <div class="row">
                    <div class="col-12">
                        <h1 class="text-primary fw-bold">Order #<?= e($order['order_number']) ?></h1>
                        <p class="text-primary mb-0"><?= e(placed_label((int)$order['placed'])) ?></p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Order details -->
        <section class="py-5">
            <div class="container">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                    <span class="badge rounded-pill <?= $active ? 'bg-secondary' : 'bg-body-secondary' ?> text-dark px-3 py-2"><?= e($statuses[$status] ?? $status) ?></span>
                    <a href="<?= $back ?>" class="btn greenbutton vfmenu rounded-pill fw-bold px-3"><?= $back_label ?></a>
                </div>

                <div class="row g-4 align-items-start">
                    <!-- Items & progress timeline -->
                    <div class="col-12 col-lg-7 d-grid gap-4">
                        <article class="card">
                            <div class="card-body p-3 p-md-4">
                                <h2 class="h5 fw-bold mb-3">Items</h2>
                                <div class="order-summary mb-3">
                                    <?php foreach ($order['items'] as $item): ?>
                                    <div class="order-item">
                                        <span><?= e($item['item_name']) ?> × <?= (int)$item['quantity'] ?></span>
                                        <span><?= peso($item['subtotal']) ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="order-total d-flex justify-content-between align-items-center">
                                    <span>Total</span>
                                    <span><?= peso($order['total_amount']) ?></span>
                                </div>
                            </div>
                        </article>

                        <article class="card">
                            <div class="card-body p-3 p-md-4">
                                <h2 class="h5 fw-bold mb-3">Order progress</h2>
                                <?php if (in_array($status, ['customer_cancelled', 'cancelled'], true)): ?>
                                    <p class="mb-0">This order was cancelled. If you think this is a mistake, please <a href="contact.php" class="text-danger text-decoration-underline">contact us</a>.</p>
                                <?php else: ?>
                                <div class="d-grid gap-2" aria-label="Order progress steps">
                                    <?php foreach ($steps as $key => $label):
                                        $position = array_search($key, $step_keys, true);
                                        if ($position < $now) {
                                            $look = 'border rounded p-2 px-3 bg-body-secondary small';
                                            $note = $position === 0 ? placed_time((int)$order['placed']) : 'Done';
                                        } elseif ($position === $now) {
                                            $look = 'border border-dark rounded p-2 px-3 bg-secondary text-dark fw-bold small';
                                            $note = $status === 'completed' ? 'Done' : 'Now';
                                        } else {
                                            $look = 'border rounded p-2 px-3 text-grey small';
                                            $note = $position === $now + 1 ? 'Next' : '';
                                        }
                                    ?>
                                    <div class="d-flex justify-content-between align-items-center <?= $look ?>" <?= $position === $now ? 'aria-current="step"' : '' ?>>
                                        <span>● <?= e($label) ?></span>
                                        <span><?= e($note) ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </article>
                    </div>

                    <!-- Pick-up or dine-in details & actions -->
                    <aside class="col-12 col-lg-5">
                        <article class="card">
                            <div class="card-body p-3 p-md-4">
                                <h2 class="h5 fw-bold mb-3"><?= $service === 'dine-in' ? 'Dine-in details' : 'Pick-up details' ?></h2>
                                <dl class="row mb-4 small">
                                    <dt class="col-5 text-grey fw-normal mb-2">Service</dt>
                                    <dd class="col-7 fw-bold mb-2"><?= e(ucfirst($order['service_type'])) ?></dd>

                                    <dt class="col-5 text-grey fw-normal mb-2"><?= time_label($service) ?></dt>
                                    <dd class="col-7 fw-bold mb-2"><?= e(pickup_label($order['pickup_time'])) ?></dd>

                                    <dt class="col-5 text-grey fw-normal mb-2">Name</dt>
                                    <dd class="col-7 fw-bold mb-2"><?= e($order['customer_name']) ?></dd>

                                    <dt class="col-5 text-grey fw-normal mb-0">Mobile number</dt>
                                    <dd class="col-7 fw-bold mb-0"><?= e($order['customer_phone']) ?></dd>
                                </dl>

                                <div class="d-grid gap-2">
                                    <?php if (!empty($_SESSION['user_id'])): ?>
                                        <a href="menu.php?reorder=<?= (int)$order['id'] ?>" class="btn greenbutton rounded-pill fw-bold">Order again</a>
                                    <?php else: ?>
                                        <a href="menu.php" class="btn greenbutton rounded-pill fw-bold">Back to menu</a>
                                    <?php endif; ?>
                                    <a href="contact.php" class="btn greenbutton vfmenu rounded-pill fw-bold">Contact us</a>
                                </div>
                            </div>
                        </article>
                    </aside>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <!-- Site footer -->
    <?php include '../include/footer-costumer.php'; ?>

</body>
</html>
