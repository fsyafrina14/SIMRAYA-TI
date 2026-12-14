<?php
declare(strict_types=1);

// Validasi, pembacaan data, dan aturan akses untuk semua endpoint.
// Seluruh query SQL telah diselaraskan dengan skema database.
date_default_timezone_set('Asia/Jakarta');

function respond(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fail(string $message): never {
    throw new InvalidArgumentException($message);
}

function val(mixed $value, string $label, int $max = 120): string {
    if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $max) {
        fail($label . ' wajib diisi dan tidak boleh terlalu panjang.');
    }
    return trim($value);
}

function num(mixed $value, string $label, float $min = 0, bool $integer = false): int|float {
    if (is_bool($value) || !is_numeric($value)) {
        fail($label . ' tidak valid.');
    }

    $n = (float)$value;

    if (!is_finite($n) || $n < $min || $n > 1000000000 ||
        ($integer && floor($n) != $n) ||
        (!$integer && round($n, 2) != $n)) {
        fail($label . ' tidak valid.');
    }

    return $integer ? (int)$n : $n;
}

function date_value(mixed $value): string {
    if (!is_string($value)) fail('Tanggal tidak valid.');

    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    if (!$d || $d->format('Y-m-d') !== $value) {
        fail('Tanggal tidak valid.');
    }

    if ($value > date('Y-m-d')) {
        fail('Tanggal tidak boleh masa depan.');
    }

    return $value;
}

function request_date_value(mixed $value): string {
    if (!is_string($value)) fail('Tanggal tidak valid.');

    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    if (!$d || $d->format('Y-m-d') !== $value) {
        fail('Tanggal tidak valid.');
    }

    if ($value < date('Y-m-d')) {
        fail('Tanggal pengajuan tidak boleh masa lalu.');
    }

    return $value;
}

function payment_value(mixed $value): string {
    $allowed = ['Tunai', 'QRIS', 'Transfer'];

    if (!is_string($value) || !in_array($value, $allowed, true)) {
        fail('Metode bayar tidak valid.');
    }

    return $value;
}

function password_value(mixed $value): string {
    if (!is_string($value) || strlen($value) < 8 || strlen($value) > 72) {
        fail('Password harus 8–72 karakter.');
    }

    return $value;
}

function query_rows(PDO $pdo, string $sql, array $args = []): array {
    $q = $pdo->prepare($sql);
    $q->execute($args);
    return $q->fetchAll();
}

function execute_sql(PDO $pdo, string $sql, array $params): void {
    $q = $pdo->prepare($sql);
    $q->execute($params);
}

function log_audit(
    PDO $pdo,
    array $u,
    string $action,
    string $table,
    mixed $record_id,
    array $detail = []
): void {
    execute_sql(
        $pdo,
        'INSERT INTO sys_audit_trails
        (audit_actor_user_id,audit_actor_username,audit_action_verb,
        audit_target_entity,audit_target_record_pk,audit_payload_json)
        VALUES(?,?,?,?,?,?)',
        [
            (int)$u['id'],
            $u['username'],
            $action,
            $table,
            $record_id === null ? null : (int)$record_id,
            $detail === [] ? null : json_encode($detail, JSON_UNESCAPED_UNICODE)
        ]
    );
}

function current_user(PDO $pdo): ?array {
    if (
        empty($_SESSION['user_id']) ||
        empty($_SESSION['last_activity']) ||
        $_SESSION['last_activity'] < time() - 28800
    ) {
        return null;
    }

    $rows = query_rows(
        $pdo,
        'SELECT user_id AS id, user_login_name AS username,
        user_full_name AS name, user_role_code AS role,
        assigned_outlet_id AS outlet_id
        FROM users WHERE user_id=?',
        [(int)$_SESSION['user_id']]
    );

    if (!$rows) return null;

    $_SESSION['last_activity'] = time();

    return $rows[0];
}

function fetch_data(PDO $pdo, array $user): array {
    $owner = $user['role'] === 'owner';
    $params = $owner ? [] : [$user['outlet_id']];

    $outlets = query_rows(
        $pdo,
        'SELECT outlet_name AS name FROM outlet'
        . ($owner ? '' : ' WHERE outlet_id=?')
        . ' ORDER BY outlet_name',
        $params
    );

    $menus = query_rows(
        $pdo,
        'SELECT m.menu_id AS id, o.outlet_name AS outlet,
        m.menu_item_name AS name, m.menu_selling_price AS price,
        m.menu_is_available AS available
        FROM menus m
        JOIN outlet o ON o.outlet_id=m.menu_outlet_id'
        . ($owner ? '' : ' WHERE m.menu_outlet_id=?')
        . ' ORDER BY m.menu_id DESC',
        $params
    );

    $stocks = query_rows(
        $pdo,
        'SELECT s.stock_id AS id, o.outlet_name AS outlet,
        s.stock_material_name AS name, s.stock_on_hand_qty AS qty,
        s.stock_uom_code AS unit, s.stock_reorder_point AS min
        FROM inv_stocks s
        JOIN outlet o ON o.outlet_id=s.stock_outlet_id'
        . ($owner ? '' : ' WHERE s.stock_outlet_id=?')
        . ' ORDER BY s.stock_id DESC',
        $params
    );

    $tx_sub = $owner
        ? 'SELECT * FROM transaksi ORDER BY sales_tx_id DESC LIMIT 1000'
        : 'SELECT * FROM transaksi WHERE sales_outlet_id=? ORDER BY sales_tx_id DESC LIMIT 1000';

    $tx = query_rows(
        $pdo,
        'SELECT x.sales_tx_id AS id, o.outlet_name AS outlet,
        x.sales_posting_date AS date, x.sales_menu_snapshot_name AS name,
        x.sales_order_qty AS qty, x.sales_unit_price_snapshot AS price,
        x.sales_payment_method AS payment, x.sales_menu_id AS menu_id
        FROM (' . $tx_sub . ') x
        JOIN outlet o ON o.outlet_id=x.sales_outlet_id
        ORDER BY x.sales_tx_id',
        $params
    );

    $exp_sub = $owner
        ? 'SELECT * FROM fin_expenses ORDER BY expense_id DESC LIMIT 1000'
        : 'SELECT * FROM fin_expenses WHERE expense_outlet_id=? ORDER BY expense_id DESC LIMIT 1000';

    $expenses = query_rows(
        $pdo,
        'SELECT x.expense_id AS id, o.outlet_name AS outlet,
        x.expense_posting_date AS date, x.expense_description AS name,
        x.expense_total_amount AS amount
        FROM (' . $exp_sub . ') x
        JOIN outlet o ON o.outlet_id=x.expense_outlet_id
        ORDER BY x.expense_id',
        $params
    );

    $req_sub = $owner
        ? 'SELECT * FROM pengajuan_kebutuhan ORDER BY req_id DESC LIMIT 1000'
        : 'SELECT * FROM pengajuan_kebutuhan WHERE req_outlet_id=? ORDER BY req_id DESC LIMIT 1000';

    $requests = query_rows(
        $pdo,
        'SELECT x.req_id AS id, o.outlet_name AS outlet,
        x.req_needed_date AS date, x.req_item_description AS name,
        x.req_requested_qty AS qty, x.req_uom_code AS unit,
        x.req_approval_status AS status
        FROM (' . $req_sub . ') x
        JOIN outlet o ON o.outlet_id=x.req_outlet_id
        ORDER BY x.req_id',
        $params
    );

    $recipes = query_rows(
        $pdo,
        'SELECT r.recipe_id AS id, r.recipe_menu_id AS menu_id,
        m.menu_item_name AS menu, s.stock_material_name AS stock,
        s.stock_uom_code AS unit, r.recipe_usage_qty AS qty_per
        FROM resep r
        JOIN menus m ON m.menu_id=r.recipe_menu_id
        JOIN inv_stocks s ON s.stock_id=r.recipe_stock_id'
        . ($owner ? '' : ' WHERE m.menu_outlet_id=?')
        . ' ORDER BY m.menu_item_name, s.stock_material_name',
        $params
    );

    $audit = $owner ? query_rows(
        $pdo,
        'SELECT audit_log_id AS id, audit_actor_username AS username,
        audit_action_verb AS action, audit_target_entity AS table_name,
        audit_target_record_pk AS record_id,
        audit_payload_json AS detail,
        audit_event_timestamp AS created_at
        FROM sys_audit_trails
        ORDER BY audit_log_id DESC LIMIT 100'
    ) : [];

    $users = $owner ? query_rows(
        $pdo,
        'SELECT u.user_id AS id, u.user_login_name AS username,
        u.user_full_name AS name, u.user_role_code AS role,
        o.outlet_name AS outlet
        FROM users u
        LEFT JOIN outlet o ON o.outlet_id=u.assigned_outlet_id
        ORDER BY u.user_id'
    ) : [];

    $outlet_list = $owner
        ? query_rows($pdo, 'SELECT outlet_id AS id, outlet_name AS name FROM outlet ORDER BY outlet_name')
        : [];

    foreach ($menus as &$x) {
        $x['id'] = (string)$x['id'];
        $x['price'] = (int)$x['price'];
        $x['available'] = (bool)$x['available'];
    }
    unset($x);

    foreach ($stocks as &$x) {
        $x['id'] = (string)$x['id'];
        $x['qty'] = (float)$x['qty'];
        $x['min'] = (float)$x['min'];
    }
    unset($x);

    foreach ($tx as &$x) {
        $x['id'] = (string)$x['id'];
        $x['price'] = (int)$x['price'];
        $x['qty'] = (int)$x['qty'];
        $x['payment'] = $x['payment'] ?? 'Tunai';
    }
    unset($x);

    foreach ($expenses as &$x) {
        $x['id'] = (string)$x['id'];
        $x['amount'] = (int)$x['amount'];
    }
    unset($x);

    foreach ($requests as &$x) {
        $x['id'] = (string)$x['id'];
        $x['qty'] = (float)$x['qty'];
    }
    unset($x);

    foreach ($recipes as &$x) {
        $x['id'] = (string)$x['id'];
        $x['menu_id'] = (string)$x['menu_id'];
        $x['qty_per'] = (float)$x['qty_per'];
    }
    unset($x);

    foreach ($audit as &$x) {
        $x['id'] = (string)$x['id'];
    }
    unset($x);

    foreach ($users as &$x) {
        $x['id'] = (string)$x['id'];
    }
    unset($x);

    foreach ($outlet_list as &$x) {
        $x['id'] = (string)$x['id'];
    }
    unset($x);

    return [
        'user' => [
            'name' => $user['name'],
            'username' => $user['username'],
            'role' => $user['role'],
            'csrf' => $_SESSION['csrf']
        ],
        'outlets' => array_column($outlets, 'name'),
        'outlet_list' => $outlet_list,
        'menus' => $menus,
        'stocks' => $stocks,
        'transactions' => $tx,
        'expenses' => $expenses,
        'requests' => $requests,
        'recipes' => $recipes,
        'audit' => $audit,
        'users' => $users
    ];
}

function outlet_id(PDO $pdo, array $user, mixed $name): int {
    $rows = query_rows(
        $pdo,
        'SELECT outlet_id AS id FROM outlet WHERE outlet_name=?',
        [val($name, 'Outlet')]
    );

    if (!$rows) fail('Outlet tidak ditemukan.');

    $id = (int)$rows[0]['id'];

    if ($user['role'] !== 'owner' && $id !== (int)$user['outlet_id']) {
        throw new DomainException('Outlet tidak diizinkan.');
    }

    return $id;
}

function record(PDO $pdo, array $user, string $table, mixed $id): array {
    $queries = [
        'menus' => 'SELECT menu_id AS id, menu_outlet_id AS outlet_id, menu_item_name AS name, menu_selling_price AS price, menu_is_available AS available FROM menus WHERE menu_id=? FOR UPDATE',
        'stocks' => 'SELECT stock_id AS id, stock_outlet_id AS outlet_id, stock_material_name AS name, stock_on_hand_qty AS qty, stock_uom_code AS unit, stock_reorder_point AS minimum FROM inv_stocks WHERE stock_id=? FOR UPDATE',
        'requests' => 'SELECT req_id AS id, req_outlet_id AS outlet_id, req_needed_date AS date, req_item_description AS name, req_requested_qty AS qty, req_uom_code AS unit, req_approval_status AS status, req_requester_user_id AS user_id FROM pengajuan_kebutuhan WHERE req_id=? FOR UPDATE',
        'transactions' => 'SELECT sales_tx_id AS id, sales_outlet_id AS outlet_id, sales_posting_date AS date, sales_menu_snapshot_name AS menu_name, sales_order_qty AS qty, sales_unit_price_snapshot AS price, sales_cashier_user_id AS user_id, sales_payment_method AS payment_method, sales_menu_id AS menu_id FROM transaksi WHERE sales_tx_id=? FOR UPDATE',
        'expenses' => 'SELECT expense_id AS id, expense_outlet_id AS outlet_id, expense_posting_date AS date, expense_description AS name, expense_total_amount AS amount, expense_recorded_by_user_id AS user_id FROM fin_expenses WHERE expense_id=? FOR UPDATE'
    ];

    if (!isset($queries[$table])) fail('Jenis data tidak valid.');

    $rows = query_rows($pdo, $queries[$table], [num($id, 'ID', 1, true)]);

    if (!$rows) fail('Data tidak ditemukan.');

    if ($user['role'] !== 'owner' &&
        (int)$rows[0]['outlet_id'] !== (int)$user['outlet_id']) {
        throw new DomainException('Data outlet lain tidak diizinkan.');
    }

    return $rows[0];
}

function check_duplicate(
    PDO $pdo,
    string $table,
    int $oid,
    string $name,
    mixed $exclude_id,
    string $label
): void {
    if ($table === 'menus') {
        $sql = 'SELECT menu_id FROM menus WHERE menu_outlet_id=? AND menu_item_name=?';
        $id_col = 'menu_id';
    } elseif ($table === 'stocks') {
        $sql = 'SELECT stock_id FROM inv_stocks WHERE stock_outlet_id=? AND stock_material_name=?';
        $id_col = 'stock_id';
    } else {
        fail('Jenis data tidak valid.');
    }

    $args = [$oid, $name];

    if ($exclude_id !== null) {
        $sql .= " AND $id_col<>?";
        $args[] = (int)$exclude_id;
    }

    if (query_rows($pdo, $sql, $args)) {
        fail($label . ' sudah ada di outlet ini.');
    }
}

function adjust_stock(PDO $pdo, int $menu_id, int $qty_delta, int $outlet_id): void {
    if ($qty_delta === 0) return;

    $recipes = query_rows(
        $pdo,
        'SELECT recipe_stock_id AS stock_id, recipe_usage_qty AS qty_per
        FROM resep WHERE recipe_menu_id=?',
        [$menu_id]
    );

    foreach ($recipes as $recipe) {
        $stock_rows = query_rows(
            $pdo,
            'SELECT stock_id AS id, stock_outlet_id AS outlet_id,
            stock_material_name AS name, stock_on_hand_qty AS qty,
            stock_uom_code AS unit
            FROM inv_stocks WHERE stock_id=? FOR UPDATE',
            [(int)$recipe['stock_id']]
        );

        if (!$stock_rows) fail('Bahan resep tidak ditemukan.');

        $stock = $stock_rows[0];

        if ((int)$stock['outlet_id'] !== $outlet_id) {
            fail('Resep dan outlet tidak cocok.');
        }

        $needed = (float)$recipe['qty_per'] * $qty_delta;
        $new_qty = round((float)$stock['qty'] - $needed, 2);

        if ($new_qty < -0.001) {
            fail(
                'Stok ' . $stock['name'] . ' tidak cukup (butuh ' .
                $needed . ' ' . $stock['unit'] . ', tersedia ' .
                $stock['qty'] . ').'
            );
        }

        execute_sql(
            $pdo,
            'UPDATE inv_stocks SET stock_on_hand_qty=? WHERE stock_id=?',
            [$new_qty, $stock['id']]
        );
    }
}

function insert_transaction(
    PDO $pdo,
    array $u,
    int $oid,
    array $menu,
    int $qty,
    string $date,
    string $payment
): int {
    adjust_stock($pdo, (int)$menu['id'], $qty, $oid);

    execute_sql(
        $pdo,
        'INSERT INTO transaksi
        (sales_outlet_id,sales_posting_date,sales_menu_snapshot_name,
        sales_order_qty,sales_unit_price_snapshot,sales_cashier_user_id,
        sales_payment_method,sales_menu_id)
        VALUES(?,?,?,?,?,?,?,?)',
        [
            $oid,
            $date,
            $menu['name'],
            $qty,
            $menu['price'],
            $u['id'],
            $payment,
            $menu['id']
        ]
    );

    $id = (int)$pdo->lastInsertId();

    log_audit(
        $pdo,
        $u,
        'tambah',
        'transaksi',
        $id,
        [
            'menu' => $menu['name'],
            'qty' => $qty,
            'total' => $qty * (int)$menu['price'],
            'payment' => $payment
        ]
    );

    return $id;
}

function mutation(PDO $pdo, array $u, array $p): void {
    $action = $p['action'] ?? '';
    // Pencatatan transaksi hanya boleh dilakukan oleh Pegawai Outlet.
    // Validasi server mencegah Owner melewati pembatasan antarmuka melalui API.
    if (in_array($action, ['transaction', 'transaction_batch'], true) && ($u['role'] ?? '') === 'owner') {
        throw new DomainException('Owner tidak dapat mencatat transaksi. Pencatatan dilakukan oleh Pegawai Outlet.');
    }
    $oid = null;

    if (in_array($action, [
        'menu', 'stock', 'transaction',
        'transaction_batch', 'expense', 'request'
    ], true)) {
        $oid = outlet_id($pdo, $u, $p['outlet'] ?? null);
    }

    switch ($action) {
        case 'menu':
            $name = val($p['name'] ?? null, 'Menu');

            check_duplicate($pdo, 'menus', $oid, $name, null, 'Menu');

            execute_sql(
                $pdo,
                'INSERT INTO menus(menu_outlet_id,menu_item_name,menu_selling_price) VALUES(?,?,?)',
                [$oid, $name, num($p['price'] ?? null, 'Harga', 0, true)]
            );

            log_audit($pdo, $u, 'tambah', 'menus', (int)$pdo->lastInsertId(), ['name' => $name]);
            break;

        case 'menu_batch':
            $items = $p['items'] ?? null;

            if (!is_array($items) || count($items) < 1 || count($items) > 50) {
                fail('Minimal 1 dan maksimal 50 menu dalam sekali penyimpanan.');
            }

            $validated = [];
            $seen = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    fail('Format data menu tidak valid.');
                }

                $name = val($item['name'] ?? null, 'Nama menu');
                $price = num($item['price'] ?? null, 'Harga', 0, true);

                $key = function_exists('mb_strtolower')
                    ? mb_strtolower($name, 'UTF-8')
                    : strtolower($name);

                if (isset($seen[$key])) {
                    fail('Ada nama menu yang sama dalam daftar input.');
                }

                $seen[$key] = true;

                check_duplicate($pdo, 'menus', $oid, $name, null, 'Menu');

                $validated[] = [
                    'name' => $name,
                    'price' => $price
                ];
            }

            foreach ($validated as $item) {
                execute_sql(
                    $pdo,
                    'INSERT INTO menus(menu_outlet_id,menu_item_name,menu_selling_price) VALUES(?,?,?)',
                    [$oid, $item['name'], $item['price']]
                );

                log_audit(
                    $pdo,
                    $u,
                    'tambah',
                    'menus',
                    (int)$pdo->lastInsertId(),
                    ['name' => $item['name'], 'price' => $item['price']]
                );
            }

            break;

        case 'editmenu':
            $r = record($pdo, $u, 'menus', $p['id'] ?? null);
            $name = val($p['name'] ?? null, 'Menu');

            check_duplicate($pdo, 'menus', (int)$r['outlet_id'], $name, $r['id'], 'Menu');

            execute_sql(
                $pdo,
                'UPDATE menus SET menu_item_name=?,menu_selling_price=? WHERE menu_id=?',
                [$name, num($p['price'] ?? null, 'Harga', 0, true), $r['id']]
            );

            log_audit($pdo, $u, 'ubah', 'menus', $r['id'], [
                'dari' => $r['name'] . ' Rp' . $r['price'],
                'ke' => $name . ' Rp' . $p['price']
            ]);
            break;

        case 'toggle_menu':
            $r = record($pdo, $u, 'menus', $p['id'] ?? null);

            execute_sql(
                $pdo,
                'UPDATE menus SET menu_is_available=? WHERE menu_id=?',
                [(int)!$r['available'], $r['id']]
            );

            log_audit($pdo, $u, 'ubah', 'menus', $r['id'], [
                'menu' => $r['name'],
                'status' => $r['available'] ? 'Habis' : 'Tersedia'
            ]);
            break;

        case 'deletemenu':
            $r = record($pdo, $u, 'menus', $p['id'] ?? null);

            execute_sql($pdo, 'DELETE FROM resep WHERE recipe_menu_id=?', [$r['id']]);
            execute_sql($pdo, 'DELETE FROM menus WHERE menu_id=?', [$r['id']]);

            log_audit($pdo, $u, 'hapus', 'menus', $r['id'], [
                'menu' => $r['name'],
                'price' => (int)$r['price']
            ]);
            break;

        case 'stock':
            $name = val($p['name'] ?? null, 'Bahan');

            check_duplicate($pdo, 'stocks', $oid, $name, null, 'Bahan');

            execute_sql(
                $pdo,
                'INSERT INTO inv_stocks
                (stock_outlet_id,stock_material_name,stock_on_hand_qty,
                stock_uom_code,stock_reorder_point)
                VALUES(?,?,?,?,?)',
                [
                    $oid,
                    $name,
                    num($p['qty'] ?? null, 'Jumlah'),
                    val($p['unit'] ?? null, 'Satuan', 30),
                    num($p['min'] ?? null, 'Batas minimum')
                ]
            );

            log_audit($pdo, $u, 'tambah', 'inv_stocks', (int)$pdo->lastInsertId(), ['name' => $name]);
            break;

        case 'editstock':
            $r = record($pdo, $u, 'stocks', $p['id'] ?? null);
            $name = val($p['name'] ?? null, 'Bahan');
            $unit = val($p['unit'] ?? null, 'Satuan', 30);

            check_duplicate($pdo, 'stocks', (int)$r['outlet_id'], $name, $r['id'], 'Bahan');

            $qty = num($p['qty'] ?? null, 'Jumlah');
            $min = num($p['min'] ?? null, 'Batas minimum');

            execute_sql(
                $pdo,
                'UPDATE inv_stocks SET stock_material_name=?,
                stock_on_hand_qty=?,stock_uom_code=?,stock_reorder_point=?
                WHERE stock_id=?',
                [$name, $qty, $unit, $min, $r['id']]
            );

            log_audit($pdo, $u, 'ubah', 'inv_stocks', $r['id'], [
                'dari' => $r['name'] . ' ' . $r['qty'] . ' ' . $r['unit'],
                'ke' => $name . ' ' . $qty . ' ' . $unit
            ]);
            break;

        case 'deletestock':
            $r = record($pdo, $u, 'stocks', $p['id'] ?? null);

            if (query_rows($pdo, 'SELECT recipe_id FROM resep WHERE recipe_stock_id=? LIMIT 1', [$r['id']])) {
                fail('Bahan masih dipakai di resep, hapus resepnya dulu.');
            }

            execute_sql($pdo, 'DELETE FROM inv_stocks WHERE stock_id=?', [$r['id']]);

            log_audit($pdo, $u, 'hapus', 'inv_stocks', $r['id'], [
                'bahan' => $r['name'],
                'qty' => (float)$r['qty'],
                'unit' => $r['unit']
            ]);
            break;

        case 'recipe':
            $menu = record($pdo, $u, 'menus', $p['menu'] ?? null);
            $stock = record($pdo, $u, 'stocks', $p['stock'] ?? null);

            if ((int)$menu['outlet_id'] !== (int)$stock['outlet_id']) {
                fail('Menu dan bahan harus satu outlet.');
            }

            if (query_rows(
                $pdo,
                'SELECT recipe_id FROM resep WHERE recipe_menu_id=? AND recipe_stock_id=?',
                [$menu['id'], $stock['id']]
            )) {
                fail('Bahan ini sudah ada di resep menu tersebut.');
            }

            $qty_per = num($p['qty_per'] ?? null, 'Jumlah per porsi', 0.01);

            execute_sql(
                $pdo,
                'INSERT INTO resep(recipe_menu_id,recipe_stock_id,recipe_usage_qty) VALUES(?,?,?)',
                [$menu['id'], $stock['id'], $qty_per]
            );

            log_audit($pdo, $u, 'tambah', 'resep', (int)$pdo->lastInsertId(), [
                'menu' => $menu['name'],
                'bahan' => $stock['name'],
                'qty_per' => $qty_per,
                'unit' => $stock['unit']
            ]);
            break;

        case 'deleterecipe':
            $rows = query_rows(
                $pdo,
                'SELECT r.recipe_id AS id, r.recipe_menu_id AS menu_id,
                r.recipe_stock_id AS stock_id, m.menu_outlet_id AS outlet_id
                FROM resep r
                JOIN menus m ON m.menu_id=r.recipe_menu_id
                WHERE r.recipe_id=? FOR UPDATE',
                [num($p['id'] ?? null, 'ID', 1, true)]
            );

            if (!$rows) fail('Data tidak ditemukan.');

            if ($u['role'] !== 'owner' &&
                (int)$rows[0]['outlet_id'] !== (int)$u['outlet_id']) {
                throw new DomainException('Data outlet lain tidak diizinkan.');
            }

            execute_sql($pdo, 'DELETE FROM resep WHERE recipe_id=?', [$rows[0]['id']]);

            log_audit($pdo, $u, 'hapus', 'resep', $rows[0]['id'], [
                'menu_id' => (int)$rows[0]['menu_id'],
                'stock_id' => (int)$rows[0]['stock_id']
            ]);
            break;

        case 'transaction':
            $menu = record($pdo, $u, 'menus', $p['menu'] ?? null);

            if ((int)$menu['outlet_id'] !== $oid || !(bool)$menu['available']) {
                fail('Menu tidak tersedia di outlet ini.');
            }

            insert_transaction(
                $pdo,
                $u,
                $oid,
                $menu,
                num($p['qty'] ?? null, 'Jumlah', 1, true),
                date_value($p['date'] ?? null),
                payment_value($p['payment'] ?? 'Tunai')
            );
            break;

        case 'transaction_batch':
            $items = $p['items'] ?? null;

            if (!is_array($items) || $items === [] || count($items) > 20) {
                fail('Keranjang kosong atau terlalu banyak (maks 20 baris).');
            }

            $date = date_value($p['date'] ?? null);
            $payment = payment_value($p['payment'] ?? 'Tunai');

            foreach ($items as $item) {
                if (!is_array($item)) fail('Isi keranjang tidak valid.');

                $menu = record($pdo, $u, 'menus', $item['menu'] ?? null);

                if ((int)$menu['outlet_id'] !== $oid || !(bool)$menu['available']) {
                    fail('Menu tidak tersedia di outlet ini.');
                }

                insert_transaction(
                    $pdo,
                    $u,
                    $oid,
                    $menu,
                    num($item['qty'] ?? null, 'Jumlah', 1, true),
                    $date,
                    $payment
                );
            }
            break;

        case 'edittransaction':
            $r = record($pdo, $u, 'transactions', $p['id'] ?? null);
            $new_qty = num($p['qty'] ?? null, 'Jumlah', 1, true);
            $new_date = date_value($p['date'] ?? null);
            $new_payment = isset($p['payment'])
                ? payment_value($p['payment'])
                : $r['payment_method'];

            if ($r['menu_id'] !== null) {
                adjust_stock($pdo, (int)$r['menu_id'], $new_qty - (int)$r['qty'], (int)$r['outlet_id']);
            }

            execute_sql(
                $pdo,
                'UPDATE transaksi SET sales_order_qty=?,
                sales_posting_date=?,sales_payment_method=? WHERE sales_tx_id=?',
                [$new_qty, $new_date, $new_payment, $r['id']]
            );

            log_audit($pdo, $u, 'ubah', 'transaksi', $r['id'], [
                'dari' => $r['menu_name'] . ' x' . $r['qty'],
                'ke' => $r['menu_name'] . ' x' . $new_qty
            ]);
            break;

        case 'deletetransaction':
            $r = record($pdo, $u, 'transactions', $p['id'] ?? null);

            if ($r['menu_id'] !== null) {
                adjust_stock($pdo, (int)$r['menu_id'], -(int)$r['qty'], (int)$r['outlet_id']);
            }

            execute_sql($pdo, 'DELETE FROM transaksi WHERE sales_tx_id=?', [$r['id']]);

            log_audit($pdo, $u, 'hapus', 'transaksi', $r['id'], [
                'menu' => $r['menu_name'],
                'qty' => (int)$r['qty'],
                'total' => (int)$r['qty'] * (int)$r['price']
            ]);
            break;

        case 'expense':
            execute_sql(
                $pdo,
                'INSERT INTO fin_expenses
                (expense_outlet_id,expense_posting_date,expense_description,
                expense_total_amount,expense_recorded_by_user_id)
                VALUES(?,?,?,?,?)',
                [
                    $oid,
                    date_value($p['date'] ?? null),
                    val($p['name'] ?? null, 'Keterangan'),
                    num($p['amount'] ?? null, 'Jumlah', 1, true),
                    $u['id']
                ]
            );

            log_audit($pdo, $u, 'tambah', 'fin_expenses', (int)$pdo->lastInsertId(), [
                'name' => $p['name'],
                'amount' => (int)$p['amount']
            ]);
            break;

        case 'editexpense':
            $r = record($pdo, $u, 'expenses', $p['id'] ?? null);

            execute_sql(
                $pdo,
                'UPDATE fin_expenses SET expense_posting_date=?,
                expense_description=?,expense_total_amount=? WHERE expense_id=?',
                [
                    date_value($p['date'] ?? null),
                    val($p['name'] ?? null, 'Keterangan'),
                    num($p['amount'] ?? null, 'Jumlah', 1, true),
                    $r['id']
                ]
            );

            log_audit($pdo, $u, 'ubah', 'fin_expenses', $r['id'], [
                'dari' => $r['name'] . ' Rp' . $r['amount'],
                'ke' => $p['name'] . ' Rp' . $p['amount']
            ]);
            break;

        case 'deleteexpense':
            $r = record($pdo, $u, 'expenses', $p['id'] ?? null);

            execute_sql($pdo, 'DELETE FROM fin_expenses WHERE expense_id=?', [$r['id']]);

            log_audit($pdo, $u, 'hapus', 'fin_expenses', $r['id'], [
                'name' => $r['name'],
                'amount' => (int)$r['amount']
            ]);
            break;

        case 'request':
            if ($u['role'] === 'owner') {
                throw new DomainException(
                    'Owner tidak dapat mengajukan kebutuhan. Pengajuan hanya dapat dilakukan oleh Pegawai Outlet.'
                );
            }

            execute_sql(
                $pdo,
                'INSERT INTO pengajuan_kebutuhan
                (req_outlet_id,req_needed_date,req_item_description,
                req_requested_qty,req_uom_code,req_requester_user_id)
                VALUES(?,?,?,?,?,?)',
                [
                    $oid,
                    request_date_value($p['date'] ?? null),
                    val($p['name'] ?? null, 'Kebutuhan'),
                    num($p['qty'] ?? null, 'Jumlah', 0.01),
                    val($p['unit'] ?? null, 'Satuan', 30),
                    $u['id']
                ]
            );

            log_audit(
                $pdo,
                $u,
                'tambah',
                'pengajuan_kebutuhan',
                (int)$pdo->lastInsertId(),
                ['name' => $p['name']]
            );
            break;

        case 'deleterequest':
            $r = record($pdo, $u, 'requests', $p['id'] ?? null);

            if ($r['status'] !== 'Menunggu') {
                fail('Pengajuan yang sudah ditinjau tidak bisa dibatalkan.');
            }

            if ($u['role'] !== 'owner' && (int)$r['user_id'] !== (int)$u['id']) {
                throw new DomainException('Hanya pengaju yang bisa membatalkan pengajuan ini.');
            }

            execute_sql($pdo, 'DELETE FROM pengajuan_kebutuhan WHERE req_id=?', [$r['id']]);

            log_audit($pdo, $u, 'hapus', 'pengajuan_kebutuhan', $r['id'], [
                'name' => $r['name'],
                'qty' => (float)$r['qty']
            ]);
            break;

        case 'approve':
        case 'reject':
            if ($u['role'] !== 'owner') {
                throw new DomainException('Hanya Owner dapat meninjau pengajuan.');
            }

            $r = record($pdo, $u, 'requests', $p['id'] ?? null);

            if ($r['status'] !== 'Menunggu') {
                fail('Pengajuan sudah ditinjau.');
            }

            $status = $action === 'approve' ? 'Disetujui' : 'Ditolak';

            // Saat disetujui, tambahkan jumlah pengajuan ke stok outlet terkait.
            // Seluruh proses berjalan dalam transaksi database yang sama agar
            // status dan stok tidak terpisah jika salah satu query gagal.
            if ($action === 'approve') {
                $request_qty = (float)$r['qty'];
                $stock_rows = query_rows(
                    $pdo,
                    'SELECT stock_id AS id, stock_on_hand_qty AS qty
                    FROM inv_stocks
                    WHERE stock_outlet_id=? AND stock_material_name=?
                    FOR UPDATE',
                    [(int)$r['outlet_id'], $r['name']]
                );

                if ($stock_rows) {
                    $stock_id = (int)$stock_rows[0]['id'];
                    $previous_qty = (float)$stock_rows[0]['qty'];
                    $new_qty = round($previous_qty + $request_qty, 2);

                    execute_sql(
                        $pdo,
                        'UPDATE inv_stocks SET stock_on_hand_qty=? WHERE stock_id=?',
                        [$new_qty, $stock_id]
                    );
                } else {
                    // Bahan belum terdaftar di outlet: buat stok baru.
                    $new_qty = $request_qty;
                    execute_sql(
                        $pdo,
                        'INSERT INTO inv_stocks
                        (stock_outlet_id, stock_material_name, stock_on_hand_qty,
                        stock_uom_code, stock_reorder_point)
                        VALUES(?,?,?,?,0)',
                        [(int)$r['outlet_id'], $r['name'], $new_qty, $r['unit']]
                    );
                    $stock_id = (int)$pdo->lastInsertId();
                    $previous_qty = 0.0;
                }

                log_audit(
                    $pdo,
                    $u,
                    'stok_masuk_pengajuan',
                    'inv_stocks',
                    $stock_id,
                    [
                        'name' => $r['name'],
                        'outlet_id' => (int)$r['outlet_id'],
                        'previous_qty' => $previous_qty,
                        'added_qty' => $request_qty,
                        'new_qty' => $new_qty,
                        'unit' => $r['unit'],
                        'request_id' => (int)$r['id']
                    ]
                );
            }

            execute_sql(
                $pdo,
                'UPDATE pengajuan_kebutuhan SET req_approval_status=? WHERE req_id=?',
                [$status, $r['id']]
            );

            log_audit(
                $pdo,
                $u,
                $action === 'approve' ? 'setujui' : 'tolak',
                'pengajuan_kebutuhan',
                $r['id'],
                [
                    'name' => $r['name'],
                    'qty' => (float)$r['qty'],
                    'unit' => $r['unit'],
                    'status' => $status
                ]
            );
            break;

        case 'addoutlet':
            if ($u['role'] !== 'owner') {
                throw new DomainException('Hanya Owner dapat menambah outlet.');
            }

            $name = val($p['name'] ?? null, 'Outlet');

            if (query_rows($pdo, 'SELECT outlet_id FROM outlet WHERE outlet_name=?', [$name])) {
                fail('Outlet sudah ada.');
            }

            execute_sql($pdo, 'INSERT INTO outlet(outlet_name) VALUES(?)', [$name]);

            log_audit($pdo, $u, 'tambah', 'outlet', (int)$pdo->lastInsertId(), ['name' => $name]);
            break;

        case 'editoutlet':
            if ($u['role'] !== 'owner') {
                throw new DomainException('Hanya Owner dapat mengubah outlet.');
            }

            $rows = query_rows(
                $pdo,
                'SELECT outlet_id AS id, outlet_name AS name
                FROM outlet WHERE outlet_id=? FOR UPDATE',
                [num($p['id'] ?? null, 'ID', 1, true)]
            );

            if (!$rows) fail('Data tidak ditemukan.');

            $name = val($p['name'] ?? null, 'Outlet');

            if (query_rows(
                $pdo,
                'SELECT outlet_id FROM outlet WHERE outlet_name=? AND outlet_id<>?',
                [$name, $rows[0]['id']]
            )) {
                fail('Outlet sudah ada.');
            }

            execute_sql(
                $pdo,
                'UPDATE outlet SET outlet_name=? WHERE outlet_id=?',
                [$name, $rows[0]['id']]
            );

            log_audit($pdo, $u, 'ubah', 'outlet', $rows[0]['id'], [
                'dari' => $rows[0]['name'],
                'ke' => $name
            ]);
            break;

        case 'deleteoutlet':
            if ($u['role'] !== 'owner') {
                throw new DomainException('Hanya Owner dapat menghapus outlet.');
            }

            $rows = query_rows(
                $pdo,
                'SELECT outlet_id AS id, outlet_name AS name
                FROM outlet WHERE outlet_id=? FOR UPDATE',
                [num($p['id'] ?? null, 'ID', 1, true)]
            );

            if (!$rows) fail('Data tidak ditemukan.');

            $checks = [
                'menus' => ['menus', 'menu_outlet_id'],
                'stocks' => ['inv_stocks', 'stock_outlet_id'],
                'transactions' => ['transaksi', 'sales_outlet_id'],
                'expenses' => ['fin_expenses', 'expense_outlet_id'],
                'requests' => ['pengajuan_kebutuhan', 'req_outlet_id'],
                'users' => ['users', 'assigned_outlet_id']
            ];

            foreach ($checks as $label => [$tbl, $col]) {
                $count = query_rows(
                    $pdo,
                    "SELECT COUNT(*) AS n FROM `$tbl` WHERE `$col`=?",
                    [$rows[0]['id']]
                );

                if ((int)$count[0]['n'] > 0) {
                    fail('Outlet tidak bisa dihapus karena masih punya data di ' . $label . '.');
                }
            }

            execute_sql($pdo, 'DELETE FROM outlet WHERE outlet_id=?', [$rows[0]['id']]);

            log_audit($pdo, $u, 'hapus', 'outlet', $rows[0]['id'], [
                'name' => $rows[0]['name']
            ]);
            break;

        case 'adduser':
            if ($u['role'] !== 'owner') {
                throw new DomainException('Hanya Owner dapat menambah pengguna.');
            }

            $username = strtolower(val($p['username'] ?? null, 'Username', 100));

            if (query_rows($pdo, 'SELECT user_id FROM users WHERE user_login_name=?', [$username])) {
                fail('Username sudah dipakai.');
            }

            $role = val($p['role'] ?? null, 'Peran', 20);

            if (!in_array($role, ['owner', 'pegawai'], true)) {
                fail('Peran harus owner atau pegawai.');
            }

            $user_outlet = $role === 'pegawai'
                ? outlet_id($pdo, $u, $p['outlet'] ?? null)
                : null;

            $hash = password_hash(password_value($p['password'] ?? null), PASSWORD_DEFAULT);

            execute_sql(
                $pdo,
                'INSERT INTO users
                (user_login_name,user_full_name,user_password_hash,
                user_role_code,assigned_outlet_id)
                VALUES(?,?,?,?,?)',
                [
                    $username,
                    val($p['name'] ?? null, 'Nama', 120),
                    $hash,
                    $role,
                    $user_outlet
                ]
            );

            log_audit($pdo, $u, 'tambah', 'users', (int)$pdo->lastInsertId(), [
                'username' => $username,
                'role' => $role
            ]);
            break;

        case 'deleteuser':
            if ($u['role'] !== 'owner') {
                throw new DomainException('Hanya Owner dapat menghapus pengguna.');
            }

            $target_id = num($p['id'] ?? null, 'ID', 1, true);

            if ($target_id === (int)$u['id']) {
                fail('Tidak bisa menghapus akun sendiri.');
            }

            $targets = query_rows(
                $pdo,
                'SELECT user_id AS id, user_login_name AS username,
                user_role_code AS role
                FROM users WHERE user_id=? FOR UPDATE',
                [$target_id]
            );

            if (!$targets) fail('Data tidak ditemukan.');

            $target = $targets[0];

            if (
                $target['role'] === 'owner' &&
                (int)query_rows(
                    $pdo,
                    "SELECT COUNT(*) AS n FROM users WHERE user_role_code='owner'"
                )[0]['n'] <= 1
            ) {
                fail('Owner terakhir tidak bisa dihapus.');
            }

            $user_checks = [
                ['transaksi', 'sales_cashier_user_id'],
                ['fin_expenses', 'expense_recorded_by_user_id'],
                ['pengajuan_kebutuhan', 'req_requester_user_id']
            ];

            foreach ($user_checks as [$tbl, $col]) {
                $count = query_rows(
                    $pdo,
                    "SELECT COUNT(*) AS n FROM `$tbl` WHERE `$col`=?",
                    [$target_id]
                );

                if ((int)$count[0]['n'] > 0) {
                    fail('Akun tidak bisa dihapus karena sudah punya riwayat (dilindungi foreign key).');
                }
            }

            execute_sql($pdo, 'DELETE FROM users WHERE user_id=?', [$target_id]);

            log_audit($pdo, $u, 'hapus', 'users', $target_id, [
                'username' => $target['username'],
                'role' => $target['role']
            ]);
            break;

        case 'changepassword':
            $rows = query_rows(
                $pdo,
                'SELECT user_id AS id, user_password_hash AS password_hash
                FROM users WHERE user_id=? FOR UPDATE',
                [(int)$u['id']]
            );

            if (
                !$rows ||
                !password_verify((string)($p['old_password'] ?? ''), $rows[0]['password_hash'])
            ) {
                fail('Password lama salah.');
            }

            $hash = password_hash(password_value($p['new_password'] ?? null), PASSWORD_DEFAULT);

            execute_sql(
                $pdo,
                'UPDATE users SET user_password_hash=? WHERE user_id=?',
                [$hash, $u['id']]
            );

            log_audit($pdo, $u, 'ubah', 'users', $u['id'], [
                'aksi' => 'ganti password'
            ]);
            break;

        default:
            fail('Tindakan tidak dikenal.');
    }
}