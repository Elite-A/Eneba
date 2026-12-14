<?php
// ---------- CORS ----------
$allowedOrigins = array_filter(array_merge(
    ['http://localhost:5173', 'http://127.0.0.1:5173'],
    array_map('trim', explode(',', getenv('FRONTEND_ORIGINS') ?: ''))
));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {   // browser preflight check
    http_response_code(204);
    exit;
}

require __DIR__ . '/db.php';   // after the headers, so even database errors carry CORS headers

// ---------- Helpers ----------
function respond($data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- Auth helpers ----------

// Reads the JSON body sent by React
function jsonBody(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

// Gets the token from the "Authorization: Bearer <token>" header
function bearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!$header && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = $value;
            }
        }
    }
    return preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $header, $m) ? strtolower($m[1]) : null;
}

// Creates a random token, stores only its hash, returns the token to give to the user
function issueToken(PDO $dbc, int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $stmt = $dbc->prepare(
        "INSERT INTO auth_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, now() + interval '30 days')"
    );
    $stmt->execute([$userId, hash('sha256', $token)]);
    return $token;
}

// Returns the logged-in user, or null
function currentUser(PDO $dbc): ?array
{
    $token = bearerToken();
    if (!$token) {
        return null;
    }
    $stmt = $dbc->prepare(
        "SELECT u.id, u.email, u.role
         FROM auth_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > now()"
    );
    $stmt->execute([hash('sha256', $token)]);
    return $stmt->fetch() ?: null;
}

// For routes that need a logged-in user
function requireUser(PDO $dbc): array
{
    $user = currentUser($dbc);
    if (!$user) {
        respond(['error' => 'Not logged in'], 401);
    }
    return $user;
}

function publicUser(array $u): array
{
    return ['id' => (int)$u['id'], 'email' => $u['email'], 'role' => $u['role']];
}

// ---------- Product list helpers (shared by the catalog and the homepage blocks) ----------

// One row per product: cheapest in-stock price, total stock, number of offers in stock
const OFFER_AGG_SQL = "
    SELECT o.product_id,
           MIN(o.price) FILTER (WHERE s.stock > 0) AS min_price,
           MIN(o.price)                            AS any_price,
           SUM(s.stock)                            AS stock,
           COUNT(*) FILTER (WHERE s.stock > 0)     AS offer_count
    FROM offers o
    CROSS JOIN LATERAL (
        SELECT COUNT(*) AS stock FROM product_keys k
        WHERE k.offer_id = o.id AND k.status = 'available'
    ) s
    WHERE o.status = 'active'
    GROUP BY o.product_id";

// The price shown on a product card: cheapest offer in stock (or any offer if all are sold out)
const PRICE_EXPR = 'COALESCE(ag.min_price, ag.any_price)';

const CATEGORIES_SQL = "(SELECT COALESCE(json_agg(c.name ORDER BY c.name), '[]'::json)
    FROM product_categories pc
    JOIN categories c ON c.id = pc.category_id
    WHERE pc.product_id = p.id)";

// A database row in the shape of a product card
function productCardRow(array $row): array
{
    return [
        'id'               => (int)$row['id'],
        'title'            => $row['title'],
        'price'            => (float)$row['price'],
        'old_price'        => isset($row['old_price']) ? (float)$row['old_price'] : null,
        'discount_percent' => isset($row['discount_percent']) ? (int)$row['discount_percent'] : null,
        'image'            => $row['image'],
        'region'           => $row['region'],
        'categories'       => json_decode($row['categories'], true),
        'stock'            => (int)$row['stock'],
        'offer_count'      => (int)$row['offer_count'],
    ];
}

// ?limit= for the homepage blocks
function limitParam(int $default = 10, int $max = 20): int
{
    return min($max, max(1, (int)($_GET['limit'] ?? $default)));
}

// ---------- Cart helpers ----------
const MAX_PER_ITEM = 10;   // most copies of one offer in a cart

// How many unsold keys an offer has
function availableKeys(PDO $dbc, int $offerId): int
{
    $stmt = $dbc->prepare("SELECT COUNT(*) FROM product_keys WHERE offer_id = ? AND status = 'available'");
    $stmt->execute([$offerId]);
    return (int)$stmt->fetchColumn();
}

// The user's cart in the shape React needs
function cartPayload(PDO $dbc, int $userId): array
{
    $stmt = $dbc->prepare("
        SELECT o.id AS offer_id, p.id AS product_id, p.title, p.image, r.name AS region,
               o.price, o.status AS offer_status, p.status AS product_status,
               COALESCE(u.display_name, 'Seller #' || u.id) AS seller_name,
               ci.quantity,
               (SELECT COUNT(*) FROM product_keys k
                 WHERE k.offer_id = o.id AND k.status = 'available') AS stock
        FROM cart_items ci
        JOIN offers o   ON o.id = ci.offer_id
        JOIN products p ON p.id = o.product_id
        JOIN regions r  ON r.id = p.region_id
        JOIN users u    ON u.id = o.seller_id
        WHERE ci.user_id = ?
        ORDER BY ci.added_at DESC");
    $stmt->execute([$userId]);

    $items = [];
    $total = 0.0;
    $count = 0;

    foreach ($stmt->fetchAll() as $row) {
        $price = (float)$row['price'];
        $qty   = (int)$row['quantity'];
        $stock = (int)$row['stock'];

        // Something the buyer needs to know about before checkout
        $problem = null;
        if ($row['offer_status'] !== 'active' || $row['product_status'] !== 'active') {
            $problem = 'No longer available';
        } elseif ($stock === 0) {
            $problem = 'Sold out';
        } elseif ($qty > $stock) {
            $problem = "Only $stock left";
        }

        $items[] = [
            'offer_id'    => (int)$row['offer_id'],
            'product_id'  => (int)$row['product_id'],
            'title'       => $row['title'],
            'image'       => $row['image'],
            'region'      => $row['region'],
            'seller_name' => $row['seller_name'],
            'price'       => $price,
            'quantity'    => $qty,
            'stock'       => $stock,
            'line_total'  => round($price * $qty, 2),
            'problem'     => $problem,
        ];
        $total += $price * $qty;
        $count += $qty;
    }

    return ['items' => $items, 'total' => round($total, 2), 'count' => $count];
}

// ---------- Order helpers ----------

// An error that should be sent to the user with a specific status code
class HttpError extends Exception
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}

// One order with its items and (for the buyer only) the keys they bought
function orderPayload(PDO $dbc, int $orderId, int $userId): ?array
{
    $stmt = $dbc->prepare(
        'SELECT id, status, total_amount, extract(epoch from created_at)::bigint AS created_epoch
         FROM orders WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;   // not found, or it belongs to someone else
    }

    $stmt = $dbc->prepare("
        SELECT oi.product_id, oi.quantity, oi.unit_price, p.title, p.image,
               COALESCE(json_agg(k.key_value ORDER BY k.id) FILTER (WHERE k.id IS NOT NULL), '[]') AS key_list
        FROM order_items oi
        JOIN products p ON p.id = oi.product_id
        LEFT JOIN product_keys k ON k.order_item_id = oi.id
        WHERE oi.order_id = ?
        GROUP BY oi.id, p.title, p.image
        ORDER BY oi.id");
    $stmt->execute([$orderId]);

    $reveal = $order['status'] === 'paid';   // keys are only shown for paid orders

    $items = array_map(fn($row) => [
        'product_id' => (int)$row['product_id'],
        'title'      => $row['title'],
        'image'      => $row['image'],
        'quantity'   => (int)$row['quantity'],
        'unit_price' => (float)$row['unit_price'],
        'keys'       => $reveal ? json_decode($row['key_list'], true) : [],
    ], $stmt->fetchAll());

    return [
        'id'         => (int)$order['id'],
        'status'     => $order['status'],
        'total'      => (float)$order['total_amount'],
        'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int)$order['created_epoch']),
        'items'      => $items,
    ];
}

// ---------- Routing ----------
// Works locally (/Eneba/products) and on a server (/products)
$base   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = substr($path, strlen($base));
$path   = preg_replace('#^/index\.php#', '', $path);   // also allow /index.php/products
$path   = '/' . trim($path, '/');                      // normalise: "/products"
$method = $_SERVER['REQUEST_METHOD'];

try {

    // GET /   -> health check
    if ($method === 'GET' && $path === '/') {
        respond(['status' => 'ok']);
    }

    // GET /categories
    if ($method === 'GET' && $path === '/categories') {
        respond($dbc->query('SELECT id, name FROM categories ORDER BY name')->fetchAll());
    }

    // GET /regions
    if ($method === 'GET' && $path === '/regions') {
        respond($dbc->query('SELECT id, name FROM regions ORDER BY name')->fetchAll());
    }

    // ---------- Homepage blocks: each one has its own endpoint and data source ----------

    // GET /home/banners   -> hero banners and side tiles, as managed in the "banners" table
    if ($method === 'GET' && $path === '/home/banners') {
        $rows = $dbc->query(
            'SELECT id, slot, kicker, title, subtitle, cta_label, link, background, image_url
             FROM banners WHERE is_active ORDER BY slot, sort_order, id'
        )->fetchAll();

        respond(array_map(fn($r) => [
            'id'         => (int)$r['id'],
            'slot'       => $r['slot'],
            'kicker'     => $r['kicker'],
            'title'      => $r['title'],
            'subtitle'   => $r['subtitle'],
            'cta_label'  => $r['cta_label'],
            'link'       => $r['link'],
            'background' => $r['background'],
            'image_url'  => $r['image_url'],
        ], $rows));
    }

    // GET /home/best-sellers?limit=10   -> products ranked by units sold in paid orders
    if ($method === 'GET' && $path === '/home/best-sellers') {
        $limit = limitParam();
        $sql = "
            SELECT p.id, p.title, p.image, r.name AS region,
                   " . PRICE_EXPR . " AS price, ag.stock, ag.offer_count,
                   " . CATEGORIES_SQL . " AS categories
            FROM products p
            JOIN regions r ON r.id = p.region_id
            JOIN (" . OFFER_AGG_SQL . ") ag ON ag.product_id = p.id
            LEFT JOIN (
                SELECT oi.product_id, SUM(oi.quantity) AS sold
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE o.status = 'paid'
                GROUP BY oi.product_id
            ) sales ON sales.product_id = p.id
            WHERE p.status = 'active' AND ag.offer_count > 0
            ORDER BY COALESCE(sales.sold, 0) DESC, p.id DESC
            LIMIT $limit";

        respond(array_map('productCardRow', $dbc->query($sql)->fetchAll()));
    }

    // GET /home/deals?limit=10   -> products whose best discounted offer (in stock) has the biggest discount
    if ($method === 'GET' && $path === '/home/deals') {
        $limit = limitParam();
        $sql = "
            SELECT p.id, p.title, p.image, r.name AS region,
                   d.price, d.old_price, d.discount AS discount_percent,
                   ag.stock, ag.offer_count,
                   " . CATEGORIES_SQL . " AS categories
            FROM products p
            JOIN regions r ON r.id = p.region_id
            JOIN (" . OFFER_AGG_SQL . ") ag ON ag.product_id = p.id
            JOIN LATERAL (
                SELECT o.price, o.old_price,
                       ROUND((o.old_price - o.price) / o.old_price * 100)::int AS discount
                FROM offers o
                WHERE o.product_id = p.id
                  AND o.status = 'active'
                  AND o.old_price IS NOT NULL
                  AND EXISTS (SELECT 1 FROM product_keys k
                               WHERE k.offer_id = o.id AND k.status = 'available')
                ORDER BY (o.old_price - o.price) / o.old_price DESC, o.price
                LIMIT 1
            ) d ON true
            WHERE p.status = 'active'
            ORDER BY d.discount DESC, p.id DESC
            LIMIT $limit";

        respond(array_map('productCardRow', $dbc->query($sql)->fetchAll()));
    }

    // GET /products?q=&category=&region=&min_price=&max_price=&sort=&limit=&offset=
    // Each product shows its cheapest offer that is in stock ("from" price)
    if ($method === 'GET' && $path === '/products') {
        $where = ["p.status = 'active'"];
        $args  = [];

        if (!empty($_GET['q'])) {
            $where[] = 'p.title ILIKE ?';
            $args[]  = '%' . $_GET['q'] . '%';
        }
        if (!empty($_GET['category'])) {
            $where[] = 'EXISTS (
                SELECT 1 FROM product_categories pc2
                JOIN categories c2 ON c2.id = pc2.category_id
                WHERE pc2.product_id = p.id AND c2.name = ?)';
            $args[] = $_GET['category'];
        }
        if (!empty($_GET['region'])) {
            $where[] = 'r.name = ?';
            $args[]  = $_GET['region'];
        }
        if (isset($_GET['min_price']) && is_numeric($_GET['min_price'])) {
            $where[] = PRICE_EXPR . ' >= ?';
            $args[]  = $_GET['min_price'];
        }
        if (isset($_GET['max_price']) && is_numeric($_GET['max_price'])) {
            $where[] = PRICE_EXPR . ' <= ?';
            $args[]  = $_GET['max_price'];
        }

        // Only allow known sort options (never put user input into ORDER BY directly)
        $orderBy = match ($_GET['sort'] ?? 'newest') {
            'price_asc'  => PRICE_EXPR . ' ASC, p.id DESC',
            'price_desc' => PRICE_EXPR . ' DESC, p.id DESC',
            default      => 'p.created_at DESC, p.id DESC',
        };

        $limit  = min(60, max(1, (int)($_GET['limit'] ?? 24)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));

        $sql = "
            SELECT p.id, p.title, p.image, r.name AS region,
                   " . PRICE_EXPR . " AS price, ag.stock, ag.offer_count,
                   " . CATEGORIES_SQL . " AS categories
            FROM products p
            JOIN regions r ON r.id = p.region_id
            JOIN (" . OFFER_AGG_SQL . ") ag ON ag.product_id = p.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY $orderBy
            LIMIT $limit OFFSET $offset";

        $stmt = $dbc->prepare($sql);
        $stmt->execute($args);

        respond(array_map('productCardRow', $stmt->fetchAll()));
    }

    // GET /products/5   -> the product and all its offers (in stock first, cheapest first)
    if ($method === 'GET' && preg_match('#^/products/(\d+)$#', $path, $m)) {
        $stmt = $dbc->prepare("
            SELECT p.id, p.title, p.description, p.image, r.name AS region,
                   " . CATEGORIES_SQL . " AS categories,
                   (SELECT ROUND(AVG(rating), 1) FROM reviews rv WHERE rv.product_id = p.id) AS rating,
                   (SELECT COUNT(*) FROM reviews rv WHERE rv.product_id = p.id) AS review_count
            FROM products p
            JOIN regions r ON r.id = p.region_id
            WHERE p.id = ? AND p.status = 'active'");
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch();

        if (!$row) {
            respond(['error' => 'Product not found'], 404);
        }

        $stmt = $dbc->prepare("
            SELECT x.id, x.seller_name, x.price, x.old_price, x.stock
            FROM (
                SELECT o.id, o.price, o.old_price,
                       COALESCE(u.display_name, 'Seller #' || u.id) AS seller_name,
                       (SELECT COUNT(*) FROM product_keys k
                         WHERE k.offer_id = o.id AND k.status = 'available') AS stock
                FROM offers o
                JOIN users u ON u.id = o.seller_id
                WHERE o.product_id = ? AND o.status = 'active'
            ) x
            ORDER BY (x.stock = 0), x.price, x.id");
        $stmt->execute([$row['id']]);

        $offers     = [];
        $totalStock = 0;
        $bestPrice  = null;   // cheapest offer that is in stock (the list is already sorted)
        foreach ($stmt->fetchAll() as $o) {
            $stock = (int)$o['stock'];
            $price = (float)$o['price'];
            $offers[] = [
                'id'          => (int)$o['id'],
                'seller_name' => $o['seller_name'],
                'price'       => $price,
                'old_price'   => $o['old_price'] !== null ? (float)$o['old_price'] : null,
                'stock'       => $stock,
            ];
            $totalStock += $stock;
            if ($stock > 0 && $bestPrice === null) {
                $bestPrice = $price;
            }
        }

        respond([
            'id'           => (int)$row['id'],
            'title'        => $row['title'],
            'description'  => $row['description'],
            'image'        => $row['image'],
            'region'       => $row['region'],
            'categories'   => json_decode($row['categories'], true),
            'price'        => $bestPrice,
            'stock'        => $totalStock,
            'rating'       => $row['rating'] !== null ? (float)$row['rating'] : null,
            'review_count' => (int)$row['review_count'],
            'offers'       => $offers,
        ]);
    }

    // POST /register  { "email": "...", "password": "..." }
    if ($method === 'POST' && $path === '/register') {
        $in       = jsonBody();
        $email    = strtolower(trim((string)($in['email'] ?? '')));
        $password = (string)($in['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            respond(['error' => 'Enter a valid email address'], 422);
        }
        if (strlen($password) < 8) {
            respond(['error' => 'Password must be at least 8 characters'], 422);
        }
        if (strlen($password) > 72) {   // bcrypt ignores everything after 72 bytes
            respond(['error' => 'Password must be at most 72 characters'], 422);
        }

        try {
            $stmt = $dbc->prepare(
                'INSERT INTO users (email, password_hash) VALUES (?, ?) RETURNING id, email, role'
            );
            $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {   // unique violation: email already exists
                respond(['error' => 'This email is already registered'], 409);
            }
            throw $e;
        }

        $user = $stmt->fetch();
        respond([
            'token' => issueToken($dbc, (int)$user['id']),
            'user'  => publicUser($user),
        ], 201);
    }

    // POST /login  { "email": "...", "password": "..." }
    if ($method === 'POST' && $path === '/login') {
        $in       = jsonBody();
        $email    = strtolower(trim((string)($in['email'] ?? '')));
        $password = (string)($in['password'] ?? '');

        $stmt = $dbc->prepare('SELECT id, email, role, password_hash FROM users WHERE lower(email) = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Always run a password check, so the response time doesn't reveal whether the email exists
        $hash = $user['password_hash'] ?? password_hash('dummy', PASSWORD_DEFAULT);
        $ok   = password_verify($password, $hash) && $user;

        if (!$ok) {
            respond(['error' => 'Invalid email or password'], 401);
        }

        $dbc->exec('DELETE FROM auth_tokens WHERE expires_at < now()');   // tidy up old tokens

        respond([
            'token' => issueToken($dbc, (int)$user['id']),
            'user'  => publicUser($user),
        ]);
    }

    // GET /me  (needs the Authorization header)
    if ($method === 'GET' && $path === '/me') {
        respond(['user' => publicUser(requireUser($dbc))]);
    }

    // POST /logout  (deletes the token that was sent)
    if ($method === 'POST' && $path === '/logout') {
        $token = bearerToken();
        if ($token) {
            $dbc->prepare('DELETE FROM auth_tokens WHERE token_hash = ?')
                ->execute([hash('sha256', $token)]);
        }
        respond(['ok' => true]);
    }

    // GET /cart
    if ($method === 'GET' && $path === '/cart') {
        $user = requireUser($dbc);
        respond(cartPayload($dbc, (int)$user['id']));
    }

    // POST /cart  { "offer_id": 7, "quantity": 1 }   (adds to what is already there)
    if ($method === 'POST' && $path === '/cart') {
        $user    = requireUser($dbc);
        $in      = jsonBody();
        $offerId = (int)($in['offer_id'] ?? 0);
        $qty     = (int)($in['quantity'] ?? 1);

        if ($offerId < 1 || $qty < 1 || $qty > MAX_PER_ITEM) {
            respond(['error' => 'Invalid offer or quantity'], 422);
        }

        $stmt = $dbc->prepare("
            SELECT o.seller_id
            FROM offers o JOIN products p ON p.id = o.product_id
            WHERE o.id = ? AND o.status = 'active' AND p.status = 'active'");
        $stmt->execute([$offerId]);
        $offer = $stmt->fetch();
        if (!$offer) {
            respond(['error' => 'Offer not found'], 404);
        }
        if ((int)$offer['seller_id'] === (int)$user['id']) {
            respond(['error' => "You can't buy your own listing"], 403);
        }

        $stock = availableKeys($dbc, $offerId);
        if ($stock < 1) {
            respond(['error' => 'Sold out'], 409);
        }

        $stmt = $dbc->prepare('SELECT quantity FROM cart_items WHERE user_id = ? AND offer_id = ?');
        $stmt->execute([$user['id'], $offerId]);
        $newQty = (int)($stmt->fetchColumn() ?: 0) + $qty;

        $limit = min(MAX_PER_ITEM, $stock);
        if ($newQty > $limit) {
            respond(['error' => "Only $limit available"], 409);
        }

        $dbc->prepare(
            'INSERT INTO cart_items (user_id, offer_id, quantity) VALUES (?, ?, ?)
             ON CONFLICT (user_id, offer_id) DO UPDATE SET quantity = EXCLUDED.quantity'
        )->execute([$user['id'], $offerId, $newQty]);

        respond(cartPayload($dbc, (int)$user['id']));
    }

    // PUT /cart/7  { "quantity": 3 }   (7 is the offer id; sets the quantity)
    if ($method === 'PUT' && preg_match('#^/cart/(\d+)$#', $path, $m)) {
        $user    = requireUser($dbc);
        $offerId = (int)$m[1];
        $qty     = (int)(jsonBody()['quantity'] ?? 0);

        if ($qty < 1 || $qty > MAX_PER_ITEM) {
            respond(['error' => 'Quantity must be between 1 and ' . MAX_PER_ITEM], 422);
        }

        $stmt = $dbc->prepare('SELECT 1 FROM cart_items WHERE user_id = ? AND offer_id = ?');
        $stmt->execute([$user['id'], $offerId]);
        if (!$stmt->fetchColumn()) {
            respond(['error' => 'Item is not in your cart'], 404);
        }

        $stock = availableKeys($dbc, $offerId);
        if ($qty > $stock) {
            respond(['error' => $stock > 0 ? "Only $stock available" : 'Sold out'], 409);
        }

        $dbc->prepare('UPDATE cart_items SET quantity = ? WHERE user_id = ? AND offer_id = ?')
            ->execute([$qty, $user['id'], $offerId]);

        respond(cartPayload($dbc, (int)$user['id']));
    }

    // DELETE /cart/7   (7 is the offer id)
    if ($method === 'DELETE' && preg_match('#^/cart/(\d+)$#', $path, $m)) {
        $user = requireUser($dbc);
        $dbc->prepare('DELETE FROM cart_items WHERE user_id = ? AND offer_id = ?')
            ->execute([$user['id'], (int)$m[1]]);
        respond(cartPayload($dbc, (int)$user['id']));
    }

    // POST /checkout  (simulated payment: the order is marked paid straight away)
    if ($method === 'POST' && $path === '/checkout') {
        $user   = requireUser($dbc);
        $userId = (int)$user['id'];

        $dbc->beginTransaction();   // everything below succeeds together, or nothing is saved
        try {
            $stmt = $dbc->prepare("
                SELECT ci.offer_id, ci.quantity, o.product_id, o.price, o.seller_id,
                       o.status AS offer_status, p.title, p.status AS product_status
                FROM cart_items ci
                JOIN offers o   ON o.id = ci.offer_id
                JOIN products p ON p.id = o.product_id
                WHERE ci.user_id = ?
                ORDER BY ci.offer_id");
            $stmt->execute([$userId]);
            $items = $stmt->fetchAll();

            if (!$items) {
                throw new HttpError('Your cart is empty', 400);
            }

            $total    = 0.0;
            $reserved = [];   // offer_id => list of key ids

            foreach ($items as $it) {
                $qty = (int)$it['quantity'];

                if ($it['offer_status'] !== 'active' || $it['product_status'] !== 'active') {
                    throw new HttpError($it['title'] . ' is no longer available', 409);
                }
                if ((int)$it['seller_id'] === $userId) {
                    throw new HttpError("You can't buy your own listing", 403);
                }

                // Lock the keys. SKIP LOCKED means another buyer's keys are ignored,
                // so two people can never receive the same key.
                $k = $dbc->prepare(
                    "SELECT id FROM product_keys
                     WHERE offer_id = ? AND status = 'available'
                     ORDER BY id LIMIT $qty
                     FOR UPDATE SKIP LOCKED"
                );
                $k->execute([$it['offer_id']]);
                $ids = $k->fetchAll(PDO::FETCH_COLUMN);

                if (count($ids) < $qty) {
                    throw new HttpError(
                        count($ids) > 0
                            ? $it['title'] . ': only ' . count($ids) . ' left'
                            : $it['title'] . ' is sold out',
                        409
                    );
                }

                $reserved[(int)$it['offer_id']] = $ids;
                $total += (float)$it['price'] * $qty;
            }

            $stmt = $dbc->prepare(
                "INSERT INTO orders (user_id, status, total_amount) VALUES (?, 'paid', ?) RETURNING id"
            );
            $stmt->execute([$userId, round($total, 2)]);
            $orderId = (int)$stmt->fetchColumn();

            foreach ($items as $it) {
                // The price is copied into the order, so later price changes don't affect it
                $stmt = $dbc->prepare(
                    'INSERT INTO order_items (order_id, product_id, offer_id, quantity, unit_price)
                     VALUES (?, ?, ?, ?, ?) RETURNING id'
                );
                $stmt->execute([$orderId, $it['product_id'], $it['offer_id'], $it['quantity'], $it['price']]);
                $itemId = (int)$stmt->fetchColumn();

                $ids   = $reserved[(int)$it['offer_id']];
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $dbc->prepare("UPDATE product_keys SET status = 'sold', order_item_id = ? WHERE id IN ($marks)")
                    ->execute(array_merge([$itemId], $ids));
            }

            $dbc->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([$userId]);
            $dbc->commit();

        } catch (HttpError $e) {
            if ($dbc->inTransaction()) {
                $dbc->rollBack();
            }
            respond(['error' => $e->getMessage()], $e->status);
        } catch (Throwable $e) {
            if ($dbc->inTransaction()) {
                $dbc->rollBack();
            }
            throw $e;   // handled by the general error handler below
        }

        respond(orderPayload($dbc, $orderId, $userId), 201);
    }

    // GET /orders  (the buyer's order history, without keys)
    if ($method === 'GET' && $path === '/orders') {
        $user = requireUser($dbc);
        $stmt = $dbc->prepare("
            SELECT o.id, o.status, o.total_amount,
                   extract(epoch from o.created_at)::bigint AS created_epoch,
                   COALESCE(SUM(oi.quantity), 0) AS item_count
            FROM orders o
            LEFT JOIN order_items oi ON oi.order_id = o.id
            WHERE o.user_id = ?
            GROUP BY o.id
            ORDER BY o.id DESC");
        $stmt->execute([$user['id']]);

        respond(array_map(fn($row) => [
            'id'         => (int)$row['id'],
            'status'     => $row['status'],
            'total'      => (float)$row['total_amount'],
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int)$row['created_epoch']),
            'item_count' => (int)$row['item_count'],
        ], $stmt->fetchAll()));
    }

    // GET /orders/7  (one order, including the keys; only for its buyer)
    if ($method === 'GET' && preg_match('#^/orders/(\d+)$#', $path, $m)) {
        $user  = requireUser($dbc);
        $order = orderPayload($dbc, (int)$m[1], (int)$user['id']);
        $order ? respond($order) : respond(['error' => 'Order not found'], 404);
    }

    respond(['error' => 'Route not found'], 404);

} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());     // details go to the log, not the browser
    respond(['error' => 'Server error'], 500);
}