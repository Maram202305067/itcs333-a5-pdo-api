<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

// Get database connection
$pdo = db();

// Helper function to send JSON response
function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Validate product data
function validateProduct(object $body): array
{
    $errors = [];

    // Validate name
    $name = isset($body->name) && is_string($body->name)
        ? trim($body->name)
        : '';

    $length = function_exists('mb_strlen')
        ? mb_strlen($name)
        : strlen($name);

    if ($name === '' || $length < 1 || $length > 100) {
        $errors['name'] = 'Name is required and must be 1-100 characters.';
    }

    // Validate price
    $price = $body->price ?? null;

    if (
        !is_int($price) &&
        !is_float($price) &&
        !(is_string($price) && is_numeric($price))
    ) {
        $errors['price'] = 'Price is required and must be a number >= 0.';
    } elseif (!is_finite((float)$price) || (float)$price < 0) {
        $errors['price'] = 'Price must be a number >= 0.';
    }

    // Validate stock (optional, default = 0)
    $stock = $body->stock ?? 0;

    if (
        !(is_int($stock) ||
          (is_string($stock) && preg_match('/^\d+$/', $stock)))
        || (int)$stock < 0
    ) {
        $errors['stock'] = 'Stock must be an integer >= 0.';
    }

    return [
        'errors' => $errors,
        'data' => [
            'name' => $name,
            'price' => (float)$price,
            'stock' => (int)$stock
        ]
    ];
}

// Read JSON request body
function getJsonBody(): object
{
    $raw = file_get_contents('php://input');
    $body = json_decode($raw);

    if (json_last_error() !== JSON_ERROR_NONE || !is_object($body)) {
        respond(400, ['error' => 'invalid JSON']);
    }

    return $body;
}

// Validate ID
function getProductId(): int
{
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id < 1) {
        respond(400, ['error' => 'invalid id']);
    }

    return $id;
}

$method = $_SERVER['REQUEST_METHOD'];

try {

    // GET: List all products or get one product
    if ($method === 'GET') {

        if (isset($_GET['id'])) {
            $id = getProductId();

            $stmt = $pdo->prepare(
                'SELECT * FROM products WHERE id = :id'
            );

            $stmt->execute(['id' => $id]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, $product);
        }

        $stmt = $pdo->prepare('SELECT * FROM products');
        $stmt->execute();

        respond(200, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // POST: Create a new product
    elseif ($method === 'POST') {

        $body = getJsonBody();
        $result = validateProduct($body);

        if (!empty($result['errors'])) {
            respond(422, [
                'error' => 'validation',
                'fields' => $result['errors']
            ]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock)
             VALUES (:name, :price, :stock)'
        );

        $stmt->execute($result['data']);

        $id = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'SELECT * FROM products WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        respond(201, $stmt->fetch(PDO::FETCH_ASSOC));
    }

    // PUT: Update an existing product
    elseif ($method === 'PUT') {

        $id = getProductId();
        $body = getJsonBody();
        $result = validateProduct($body);

        if (!empty($result['errors'])) {
            respond(422, [
                'error' => 'validation',
                'fields' => $result['errors']
            ]);
        }

        $stmt = $pdo->prepare(
            'UPDATE products
             SET name = :name, price = :price, stock = :stock
             WHERE id = :id'
        );

        $stmt->execute([
            'name' => $result['data']['name'],
            'price' => $result['data']['price'],
            'stock' => $result['data']['stock'],
            'id' => $id
        ]);

        if ($stmt->rowCount() === 0) {
            // Check whether the product exists
            $check = $pdo->prepare(
                'SELECT id FROM products WHERE id = :id'
            );

            $check->execute(['id' => $id]);

            if (!$check->fetch()) {
                respond(404, ['error' => 'not found']);
            }
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM products WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        respond(200, $stmt->fetch(PDO::FETCH_ASSOC));
    }

    // DELETE: Delete a product
    elseif ($method === 'DELETE') {

        $id = getProductId();

        $stmt = $pdo->prepare(
            'DELETE FROM products WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, ['deleted' => true]);
    }

    // Unsupported HTTP method
    else {
        header('Allow: GET, POST, PUT, DELETE');
        respond(405, ['error' => 'method not allowed']);
    }

} catch (PDOException $e) {
    respond(500, ['error' => 'database error']);
}
