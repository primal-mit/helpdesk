<?php
session_start();

header('Content-Type: application/json');

require_once __DIR__ . '/../models/Database.php';
require_once __DIR__ . '/../models/Category.php';

// Send JSON response
function response($statusCode, $data) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit();
}

// Check authentication
if (!isset($_SESSION['user_id'])) {
    response(401, [
        'success' => false,
        'message' => 'Authentication required.'
    ]);
}

// Check administrator permission
if ($_SESSION['role'] !== 'Administrator') {
    response(403, [
        'success' => false,
        'message' => 'Access denied.'
    ]);
}

try {
    $category = new Category();

    $method = $_SERVER['REQUEST_METHOD'];
    $id = $_GET['id'] ?? null;

    // Validate category ID
    if ($id !== null && 
        !filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ])) {
        response(400, [
            'success' => false,
            'message' => 'Invalid category ID.'
        ]);
    }

    // Read JSON input for POST and PUT
    if ($method === 'POST' || $method === 'PUT') {
        $data = json_decode(
            file_get_contents('php://input'), true
        );

        if (!is_array($data)) {
            response(400, [
                'success' => false,
                'message' => 'Invalid JSON request.'
            ]);
        }

        if (!is_string($data['name'] ?? '') ||
            !is_string($data['description'] ?? '')) {
            response(400, [
                'success' => false,
                'message' => 'Invalid category details.'
            ]);
        }

        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
    }

    switch ($method) {
        // READ
        case 'GET':
            if ($id !== null) {
                $result = $category->getCategoryById($id);

                if (!$result) {
                    response(404, [
                        'success' => false,
                        'message' => 'Category not found.' 
                    ]);
                }
            } else {
                $result = $category->getCategories();
            }
            response(200, [
                'success' => true,
                'data' => $result
            ]);
            break;

        // CREATE
        case 'POST':

            if ($name === '') {
                response(400, [
                    'success' => false,
                    'message' => 'Category name is required.'
                ]);
            }

            unset($_SESSION['error']);

            $result = $category->create(
                $name, $description
            );

            if ($result) {
                response(201, [
                    'success' => true,
                    'message' => 'Category created successfully.'
                ]);
            }

            $message = $_SESSION['error']
                ?? 'Failed to create category.';

            unset($_SESSION['error']);

            $status = str_contains($message, 'already exists')
                ? 409 : 500;

            response($status, [
                'success' => false,
                'message' => $message
            ]);
            break;

        // UPDATE
        case 'PUT':

            if ($id === null || $name === '') {
                response(400, [
                    'success' => false,
                    'message' => 'Category ID and name are required.'
                ]);
            }
            if (!$category->getCategoryById($id)) {
                response(404, [
                    'success' => false,
                    'message' => 'Category not found.'
                ]);
            }

            unset($_SESSION['error']);

            $result = $category->update(
                $id, $name, $description
            );

            if ($result) {
                response(200, [
                    'success' => true,
                    'message' => 'Category updated successfully.'
                ]);
            }

            $message = $_SESSION['error']
                ?? 'Failed to update category.';

            unset($_SESSION['error']);

            $status = str_contains($message, 'already exists')
                ? 409 : 500;

            response($status, [
                'success' => false,
                'message' => $message
            ]);

            break;

        // DELETE
        case 'DELETE':

            if ($id === null) {
                response(400, [
                    'success' => false,
                    'message' => 'Category ID is required.'
                ]);
            }
            if (!$category->getCategoryById($id)) {
                response(404, [
                    'success' => false,
                    'message' => 'Category not found.'
                ]);
            }

            unset($_SESSION['error']);

            $result = $category->delete($id);

            if ($result) {
                response(200, [
                    'success' => true,
                    'message' => 'Category deleted successfully.'
                ]);
            }

            unset($_SESSION['error']);

            response(500, [
                'success' => false,
                'message' => 'Failed to delete category.'
            ]);

            break;

        // Unsupported HTTP method
        default:

            header('Allow: GET, POST, PUT, DELETE');

            response(405, [
                'success' => false,
                'message' => 'Method not allowed.'
            ]);
    }

} catch (PDOException $e) {

    // Foreign key constraint violation
    if (($e->errorInfo[1] ?? null) == 1451) {
        response(409, [
            'success' => false,
            'message' => 'Category is in use and cannot be deleted.'
        ]);
    }

    error_log($e->getMessage());

    response(500, [
        'success' => false,
        'message' => 'Database operation failed.'
    ]);

} catch (Throwable $e) {

    error_log($e->getMessage());

    response(500, [
        'success' => false,
        'message' => 'Internal server error.'
    ]);
}