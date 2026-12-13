<?php
require __DIR__ . '/db.php';

// ---------- CORS ----------
$allowedOrigins = [
    'http://localhost:5173',
    'http://127.0.0.1:5173',
];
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

// ---------- Cart helpers ----------
const MAX_PER_ITEM = 10;   // most copies of one product in a cart

// How many unsold keys a product has
function availableKeys(PDO $dbc, int $productId): int
{
    $stmt = $dbc->prepare("SELECT COUNT(*) FROM product_keys WHERE product_id = ? AND status = 'available'");
    $stmt->execute([$productId]);
    return (int)$stmt->fetchColumn();
}

// The user's cart in the shape React needs
function cartPayload(PDO $dbc, int $userId): array
{
    $stmt = $dbc->prepare("
        SELECT p.id AS product_id, p.title, p.price, p.image, p.status, r.name AS region,
               ci.quantity,
               (SELECT COUNT(*) FROM product_keys k
                 WHERE k.product_id = p.id AND k.status = 'available') AS stock
        FROM cart_items ci
        JOIN products p ON p.id = ci.product_id
        JOIN regions r  ON r.id = p.region_id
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
        if ($row['status'] !== 'active') {
            $problem = 'No longer available';
        } elseif ($stock === 0) {
            $problem = 'Sold out';
        } elseif ($qty > $stock) {
            $problem = "Only $stock left";
        }

        $items[] = [
            'product_id' => (int)$row['product_id'],
            'title'      => $row['title'],
            'price'      => $price,
            'image'      => $row['image'],
            'region'     => $row['region'],
            'quantity'   => $qty,
            'stock'      => $stock,
            'line_total' => round($price * $qty, 2),
            'problem'    => $problem,
        ];
        $total += $price * $qty;
        $count += $qty;
    }

    return ['items' => $items, 'total' => round($total, 2), 'count' => $count];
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

    // GET /products?q=&category=&region=&min_price=&max_price=&sort=&limit=&offset=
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
            $where[] = 'p.price >= ?';
            $args[]  = $_GET['min_price'];
        }
        if (isset($_GET['max_price']) && is_numeric($_GET['max_price'])) {
            $where[] = 'p.price <= ?';
            $args[]  = $_GET['max_price'];
        }

        // Only allow known sort options (never put user input into ORDER BY directly)
        $orderBy = match ($_GET['sort'] ?? 'newest') {
            'price_asc'  => 'p.price ASC',
            'price_desc' => 'p.price DESC',
            default      => 'p.created_at DESC',
        };

        $limit  = min(60, max(1, (int)($_GET['limit'] ?? 24)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));

        $sql = "
            SELECT p.id, p.title, p.price, p.image, r.name AS region,
                   COALESCE(json_agg(DISTINCT c.name) FILTER (WHERE c.name IS NOT NULL), '[]') AS categories,
                   (SELECT COUNT(*) FROM product_keys k
                     WHERE k.product_id = p.id AND k.status = 'available') AS stock
            FROM products p
            JOIN regions r ON r.id = p.region_id
            LEFT JOIN product_categories pc ON pc.product_id = p.id
            LEFT JOIN categories c ON c.id = pc.category_id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY p.id, r.name
            ORDER BY $orderBy
            LIMIT $limit OFFSET $offset";

        $stmt = $dbc->prepare($sql);
        $stmt->execute($args);

        $products = array_map(fn($row) => [
            'id'         => (int)$row['id'],
            'title'      => $row['title'],
            'price'      => (float)$row['price'],
            'image'      => $row['image'],
            'region'     => $row['region'],
            'categories' => json_decode($row['categories'], true),
            'stock'      => (int)$row['stock'],
        ], $stmt->fetchAll());

        respond($products);
    }

    // GET /products/5
    if ($method === 'GET' && preg_match('#^/products/(\d+)$#', $path, $m)) {
        $stmt = $dbc->prepare("
            SELECT p.id, p.title, p.price, p.description, p.image, p.seller_id,
                   r.name AS region,
                   COALESCE(json_agg(DISTINCT c.name) FILTER (WHERE c.name IS NOT NULL), '[]') AS categories,
                   (SELECT COUNT(*) FROM product_keys k
                     WHERE k.product_id = p.id AND k.status = 'available') AS stock,
                   (SELECT ROUND(AVG(rating), 1) FROM reviews rv WHERE rv.product_id = p.id) AS rating,
                   (SELECT COUNT(*) FROM reviews rv WHERE rv.product_id = p.id) AS review_count
            FROM products p
            JOIN regions r ON r.id = p.region_id
            LEFT JOIN product_categories pc ON pc.product_id = p.id
            LEFT JOIN categories c ON c.id = pc.category_id
            WHERE p.id = ? AND p.status = 'active'
            GROUP BY p.id, r.name");
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch();

        if (!$row) {
            respond(['error' => 'Product not found'], 404);
        }

        respond([
            'id'           => (int)$row['id'],
            'title'        => $row['title'],
            'price'        => (float)$row['price'],
            'description'  => $row['description'],
            'image'        => $row['image'],
            'region'       => $row['region'],
            'seller_id'    => (int)$row['seller_id'],
            'categories'   => json_decode($row['categories'], true),
            'stock'        => (int)$row['stock'],
            'rating'       => $row['rating'] !== null ? (float)$row['rating'] : null,
            'review_count' => (int)$row['review_count'],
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

    // POST /cart  { "product_id": 2, "quantity": 1 }   (adds to what is already there)
    if ($method === 'POST' && $path === '/cart') {
        $user      = requireUser($dbc);
        $in        = jsonBody();
        $productId = (int)($in['product_id'] ?? 0);
        $qty       = (int)($in['quantity'] ?? 1);

        if ($productId < 1 || $qty < 1 || $qty > MAX_PER_ITEM) {
            respond(['error' => 'Invalid product or quantity'], 422);
        }

        $stmt = $dbc->prepare("SELECT seller_id FROM products WHERE id = ? AND status = 'active'");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            respond(['error' => 'Product not found'], 404);
        }
        if ((int)$product['seller_id'] === (int)$user['id']) {
            respond(['error' => "You can't buy your own listing"], 403);
        }

        $stock = availableKeys($dbc, $productId);
        if ($stock < 1) {
            respond(['error' => 'Sold out'], 409);
        }

        $stmt = $dbc->prepare('SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$user['id'], $productId]);
        $newQty = (int)($stmt->fetchColumn() ?: 0) + $qty;

        $limit = min(MAX_PER_ITEM, $stock);
        if ($newQty > $limit) {
            respond(['error' => "Only $limit available"], 409);
        }

        $dbc->prepare(
            'INSERT INTO cart_items (user_id, product_id, quantity) VALUES (?, ?, ?)
             ON CONFLICT (user_id, product_id) DO UPDATE SET quantity = EXCLUDED.quantity'
        )->execute([$user['id'], $productId, $newQty]);

        respond(cartPayload($dbc, (int)$user['id']));
    }

    // PUT /cart/2  { "quantity": 3 }   (sets the quantity)
    if ($method === 'PUT' && preg_match('#^/cart/(\d+)$#', $path, $m)) {
        $user      = requireUser($dbc);
        $productId = (int)$m[1];
        $qty       = (int)(jsonBody()['quantity'] ?? 0);

        if ($qty < 1 || $qty > MAX_PER_ITEM) {
            respond(['error' => 'Quantity must be between 1 and ' . MAX_PER_ITEM], 422);
        }

        $stmt = $dbc->prepare('SELECT 1 FROM cart_items WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$user['id'], $productId]);
        if (!$stmt->fetchColumn()) {
            respond(['error' => 'Item is not in your cart'], 404);
        }

        $stock = availableKeys($dbc, $productId);
        if ($qty > $stock) {
            respond(['error' => $stock > 0 ? "Only $stock available" : 'Sold out'], 409);
        }

        $dbc->prepare('UPDATE cart_items SET quantity = ? WHERE user_id = ? AND product_id = ?')
            ->execute([$qty, $user['id'], $productId]);

        respond(cartPayload($dbc, (int)$user['id']));
    }

    // DELETE /cart/2
    if ($method === 'DELETE' && preg_match('#^/cart/(\d+)$#', $path, $m)) {
        $user = requireUser($dbc);
        $dbc->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?')
            ->execute([$user['id'], (int)$m[1]]);
        respond(cartPayload($dbc, (int)$user['id']));
    }

    respond(['error' => 'Route not found'], 404);

} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());     // details go to the log, not the browser
    respond(['error' => 'Server error'], 500);
}