<?php
session_start();

header('Content-Type: application/json');

require_once __DIR__ . '/../models/Database.php';
require_once __DIR__ . '/../models/User.php';

// Send JSON response
function response($statusCode, $data) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit();
}

// Remove sensitive information from response
function safeUserData($user) {
    return array_intersect_key($user, array_flip([
        'id',
        'first_name',
        'last_name',
        'username',
        'role',
        'status',
        'phone_number',
        'email',
        'is_enabled'
    ]));
}

// Validate user input
function validateUserData() {

    $data = json_decode(
        file_get_contents('php://input'), true
    );

    if (!is_array($data)) {
        response(400, [
            'success' => false,
            'message' => 'Invalid JSON request.'
        ]);
    }

    $fields = [
        'first_name',
        'last_name',
        'username',
        'role',
        'status',
        'phone_number',
        'email'
    ];

    foreach ($fields as $field) {
        if (!isset($data[$field]) ||
            !is_string($data[$field]) ||
            trim($data[$field]) === '') {

            response(400, [
                'success' => false,
                'message' => "$field is required."
            ]);
        }

        $data[$field] = trim($data[$field]);
    }

    // Validate username
    if (strlen($data['username']) < 4) {
        response(400, [
            'success' => false,
            'message' => 'Username must contain at least 4 characters.'
        ]);
    }

    // Validate email
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        response(400, [
            'success' => false,
            'message' => 'Invalid email address.'
        ]);
    }

    // Validate phone number
    if (!preg_match('/^0[0-9]{9}$/', $data['phone_number'])) {
        response(400, [
            'success' => false,
            'message' => 'Invalid phone number.'
        ]);
    }

    // Validate role
    $roles = ['Administrator', 'Agent', 'Requester'];

    if (!in_array($data['role'], $roles, true)) {
        response(400, [
            'success' => false,
            'message' => 'Invalid user role.'
        ]);
    }

    // Validate status
    $statuses = ['Active', 'Inactive'];

    if (!in_array($data['status'], $statuses, true)) {
        response(400, [
            'success' => false,
            'message' => 'Invalid user status.'
        ]);
    }

    return $data;
}


// Handle model errors
function modelError($defaultMessage) {

    $message = $_SESSION['error'] ?? '';
    unset($_SESSION['error']);

    if (strpos($message, 'already exists') !== false) {
        response(409, [
            'success' => false,
            'message' => $message
        ]);
    }

    response(500, [
        'success' => false,
        'message' => $defaultMessage
    ]);
}


// Check authentication
if (!isset($_SESSION['user_id'])) {
    response(401, [
        'success' => false,
        'message' => 'Authentication required.'
    ]);
}


try {

    $user = new User();

    // Check current administrator permissions
    $currentUser = $user->getUserById(
        $_SESSION['user_id']
    );

    if (!$currentUser ||
        (int)$currentUser['is_enabled'] !== 1 ||
        $currentUser['status'] !== 'Active' ||
        $currentUser['role'] !== 'Administrator') {

        response(403, [
            'success' => false,
            'message' => 'Access denied.'
        ]);
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $id = $_GET['id'] ?? null;

    // Validate user ID
    if ($id !== null &&
        !filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ])) {

        response(400, [
            'success' => false,
            'message' => 'Invalid user ID.'
        ]);
    }

    unset($_SESSION['error']);

    switch ($method) {

        // READ USERS
        case 'GET':

            // Get specific user
            if ($id !== null) {

                $result = $user->getUserById($id);

                if (!$result) {
                    response(404, [
                        'success' => false,
                        'message' => 'User not found.'
                    ]);
                }

                response(200, [
                    'success' => true,
                    'data' => safeUserData($result)
                ]);
            }

            // Optional filters
            $filter_name = $_GET['name'] ?? '';
            $filter_role = $_GET['role'] ?? '';
            $filter_status = $_GET['status'] ?? '';

            foreach ([$filter_name, $filter_role, $filter_status] as $filter) {
                if (!is_string($filter)) {
                    response(400, [
                        'success' => false,
                        'message' => 'Invalid filter value.'
                    ]);
                }
            }

            // Get soft-deleted users
            if (($_GET['deleted'] ?? '') === '1') {

                $result = $user->getDeletedUsers(
                    $filter_name,
                    $filter_role,
                    $filter_status
                );

            } else {

                // Get enabled users
                $result = $user->getUsers(
                    $filter_name,
                    $filter_role,
                    $filter_status
                );
            }

            response(200, [
                'success' => true,
                'data' => array_map('safeUserData', $result)
            ]);

            break;


        // CREATE USER
        case 'POST':

            $data = validateUserData();

            $result = $user->create(
                $data['first_name'],
                $data['last_name'],
                $data['username'],
                $data['role'],
                $data['status'],
                $data['phone_number'],
                $data['email']
            );

            if ($result) {
                response(201, [
                    'success' => true,
                    'message' => 'User created successfully.'
                ]);
            }

            modelError('Failed to create user.');

            break;


        // UPDATE USER
        case 'PUT':

            if ($id === null) {
                response(400, [
                    'success' => false,
                    'message' => 'User ID is required.'
                ]);
            }

            $existingUser = $user->getUserById($id);

            if (!$existingUser) {
                response(404, [
                    'success' => false,
                    'message' => 'User not found.'
                ]);
            }

            if ((int)$existingUser['is_enabled'] !== 1) {
                response(409, [
                    'success' => false,
                    'message' => 'Restore the user before updating.'
                ]);
            }

            $data = validateUserData();

            // Prevent administrator from removing
            // their own administrator privileges
            if ((int)$id === (int)$_SESSION['user_id'] &&
                ($data['role'] !== 'Administrator' ||
                 $data['status'] !== 'Active')) {

                response(400, [
                    'success' => false,
                    'message' => 'Cannot disable your own administrator access.'
                ]);
            }

            $result = $user->update(
                $id,
                $data['first_name'],
                $data['last_name'],
                $data['username'],
                $data['role'],
                $data['status'],
                $data['phone_number'],
                $data['email']
            );

            if ($result) {
                response(200, [
                    'success' => true,
                    'message' => 'User updated successfully.'
                ]);
            }

            modelError('Failed to update user.');

            break;


        // SOFT DELETE USER
        case 'DELETE':

            if ($id === null) {
                response(400, [
                    'success' => false,
                    'message' => 'User ID is required.'
                ]);
            }

            // Prevent deleting own account
            if ((int)$id === (int)$_SESSION['user_id']) {
                response(400, [
                    'success' => false,
                    'message' => 'You cannot delete your own account.'
                ]);
            }

            $existingUser = $user->getUserById($id);

            if (!$existingUser) {
                response(404, [
                    'success' => false,
                    'message' => 'User not found.'
                ]);
            }

            if ((int)$existingUser['is_enabled'] === 0) {
                response(409, [
                    'success' => false,
                    'message' => 'User is already deleted.'
                ]);
            }

            $result = $user->softDelete($id);

            if ($result) {
                response(200, [
                    'success' => true,
                    'message' => 'User deleted successfully.'
                ]);
            }

            modelError('Failed to delete user.');

            break;


        // RESTORE USER
        case 'PATCH':

            if ($id === null) {
                response(400, [
                    'success' => false,
                    'message' => 'User ID is required.'
                ]);
            }

            $existingUser = $user->getUserById($id);

            if (!$existingUser) {
                response(404, [
                    'success' => false,
                    'message' => 'User not found.'
                ]);
            }

            if ((int)$existingUser['is_enabled'] === 1) {
                response(409, [
                    'success' => false,
                    'message' => 'User is already enabled.'
                ]);
            }

            $result = $user->restore($id);

            if ($result) {
                response(200, [
                    'success' => true,
                    'message' => 'User restored successfully.'
                ]);
            }

            modelError('Failed to restore user.');

            break;


        // Unsupported HTTP methods
        default:

            header('Allow: GET, POST, PUT, DELETE, PATCH');

            response(405, [
                'success' => false,
                'message' => 'Method not allowed.'
            ]);
    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    response(500, [
        'success' => false,
        'message' => 'Internal server error.'
    ]);
}