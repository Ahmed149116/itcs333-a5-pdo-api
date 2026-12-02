<?php
declare(strict_types=1);

/**
 * ITCS333 A5 — products CRUD API (PDO + prepared statements).
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

function respond(int $code, $data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function findProduct(PDO $pdo, int $id)
{
    $s = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch(PDO::FETCH_ASSOC);
}

function normalize(array $row): array
{
    $row['id'] = (int)$row['id'];
    $row['price'] = (float)$row['price'];
    $row['stock'] = (int)$row['stock'];
    return $row;
}

function validateInput($in): array
{
    $errors = [];
    if (!is_array($in)) {
        return [[], ['body' => 'invalid JSON']];
    }

    $name = $in['name'] ?? null;
    if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 100) {
        $errors['name'] = 'required, 1-100 chars';
    }

    $price = $in['price'] ?? null;
    if (!is_numeric($price) || (float)$price < 0) {
        $errors['price'] = 'required, number >= 0';
    }

    $stock = $in['stock'] ?? 0;
    if (is_string($stock) && ctype_digit($stock)) {
        $stock = (int)$stock;
    }
    if (!is_int($stock) || $stock < 0) {
        $errors['stock'] = 'integer >= 0';
    }

    return [[
        'name'  => is_string($name) ? $name : '',
        'price' => is_numeric($price) ? (float)$price : 0,
        'stock' => is_int($stock) ? $stock : 0,
    ], $errors];
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];

    $id = null;
    if (isset($_GET['id'])) {
        if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) {
            respond(404, ['error' => 'not found']);
        }
        $id = (int)$_GET['id'];
    }

    switch ($method) {
        case 'GET':
            if ($id === null) {
                $rows = $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id')
                            ->fetchAll(PDO::FETCH_ASSOC);
                respond(200, array_map('normalize', $rows));
            }
            $row = findProduct($pdo, $id);
            if (!$row) {
                respond(404, ['error' => 'not found']);
            }
            respond(200, normalize($row));
            break;

        case 'POST':
            [$data, $errors] = validateInput(json_decode(file_get_contents('php://input'), true));
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $s = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)');
            $s->execute([$data['name'], $data['price'], $data['stock']]);
            $newId = (int)$pdo->lastInsertId();
            respond(201, normalize(findProduct($pdo, $newId)));
            break;

        case 'PUT':
            if ($id === null || !findProduct($pdo, $id)) {
                respond(404, ['error' => 'not found']);
            }
            [$data, $errors] = validateInput(json_decode(file_get_contents('php://input'), true));
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $s = $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?');
            $s->execute([$data['name'], $data['price'], $data['stock'], $id]);
            respond(200, normalize(findProduct($pdo, $id)));
            break;

        case 'DELETE':
            if ($id === null || !findProduct($pdo, $id)) {
                respond(404, ['error' => 'not found']);
            }
            $s = $pdo->prepare('DELETE FROM products WHERE id = ?');
            $s->execute([$id]);
            respond(200, ['deleted' => true]);
            break;

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Throwable $e) {
    respond(500, ['error' => 'server error']);
}