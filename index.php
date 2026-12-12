<?php
require __DIR__ . '/db.php';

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

    respond(['error' => 'Route not found'], 404);

} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());     // details go to the log, not the browser
    respond(['error' => 'Server error'], 500);
}