<?php
session_start();

header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../models/Database.php';
require_once __DIR__ . '/../models/User.php';


// Send JSON response
function response($statusCode, $data) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit();
}


// Send error response
function errorResponse($statusCode, $message) {
    response($statusCode, [
        'success' => false,
        'message' => $message
    ]);
}


// Read JSON request data
function getRequestData() {

    $data = json_decode(
        file_get_contents('php://input'), true
    );

    if (!is_array($data)) {
        errorResponse(400, 'Invalid JSON request.');
    }

    return $data;
}


// Remove sensitive information
function safeUserData($user) {

    unset($user['password']);

    return $user;
}


// Validate signup details
function validateSignupData($data) {

    $fields = [
        'first_name',
        'last_name',
        'username',
        'phone_number',
        'email'
    ];

    foreach ($fields as $field) {

        if (!isset($data[$field]) ||
            !is_string($data[$field]) ||
            trim($data[$field]) === '') {

            errorResponse(400, "$field is required.");
        }

        $data[$field] = trim($data[$field]);
    }

    // Validate username
    if (strlen($data['username']) < 4) {
        errorResponse(
            400,
            'Username must contain at least 4 characters.'
        );
    }

    // Validate email
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        errorResponse(400, 'Invalid email address.');
    }

    // Validate phone number
    if (!preg_match('/^0[0-9]{9}$/', $data['phone_number'])) {
        errorResponse(400, 'Invalid phone number.');
    }

    // Validate password
    if (!isset($data['password']) ||
        !is_string($data['password']) ||
        strlen($data['password']) < 8 ||
        strlen($data['password']) > 72 ||
        str_contains($data['password'], "\0")) {

        errorResponse(
            400,
            'Password must contain 8 to 72 bytes without null characters.'
        );
    }

    // Do not allow public registration of privileged roles
    if (isset($data['role']) &&
        $data['role'] !== 'Requester') {

        errorResponse(
            400,
            'Only requester registration is allowed.'
        );
    }

    return $data;
}


try {

    $user = new User();

    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    unset($_SESSION['error']);

    switch ($action) {

        // SIGNUP
        case 'signup':

            if ($method !== 'POST') {
                header('Allow: POST');
                errorResponse(405, 'Method not allowed.');
            }

            $data = validateSignupData(
                getRequestData()
            );

            // Check duplicate email
            if ($user->checkEmailExists($data['email'])) {
                errorResponse(
                    409,
                    'Email address already exists.'
                );
            }

            // Public registration is restricted to requesters
            $role = 'Requester';

            $result = $user->signup(
                $data['first_name'],
                $data['last_name'],
                $data['username'],
                $role,
                $data['phone_number'],
                $data['email'],
                $data['password']
            );

            if ($result) {

                response(201, [
                    'success' => true,
                    'message' => 'User registered successfully.'
                ]);
            }

            $message = $_SESSION['error'] ?? '';
            unset($_SESSION['error']);

            if (str_contains($message, 'already exists')) {
                errorResponse(409, $message);
            }

            errorResponse(500, 'Failed to register user.');

            break;


        // LOGIN
        case 'login':

            if ($method !== 'POST') {
                header('Allow: POST');
                errorResponse(405, 'Method not allowed.');
            }

            $data = getRequestData();

            $username = $data['username'] ?? '';
            $password = $data['password'] ?? '';

            if (!is_string($username) ||
                trim($username) === '') {

                errorResponse(400, 'Username is required.');
            }

            if (!is_string($password) ||
                $password === '') {

                errorResponse(400, 'Password is required.');
            }

            $username = trim($username);

            $loggedInUser = $user->login(
                $username,
                $password
            );

            if (!$loggedInUser) {

                unset($_SESSION['error']);

                errorResponse(
                    401,
                    'Invalid credentials or inactive account.'
                );
            }

            // Prevent disabled users from logging in
            if ((int)$loggedInUser['is_enabled'] !== 1) {

                errorResponse(
                    403,
                    'Your account has been disabled.'
                );
            }

            // Prevent session fixation
            session_regenerate_id(true);

            $_SESSION = [];

            // Store the same session fields as the web controller
            $_SESSION['user_id'] = $loggedInUser['id'];

            $_SESSION['first_name'] =
                $loggedInUser['first_name'];

            $_SESSION['last_name'] =
                $loggedInUser['last_name'];

            $_SESSION['name'] =
                $loggedInUser['first_name'] . ' ' .
                $loggedInUser['last_name'];

            $_SESSION['username'] =
                $loggedInUser['username'];

            $_SESSION['role'] =
                $loggedInUser['role'];

            response(200, [
                'success' => true,
                'message' => 'Login successful.',
                'data' => safeUserData($loggedInUser)
            ]);

            break;


        // GET AUTHENTICATED USER
        case 'me':

            if ($method !== 'GET') {
                header('Allow: GET');
                errorResponse(405, 'Method not allowed.');
            }

            if (!isset($_SESSION['user_id'])) {

                errorResponse(
                    401,
                    'Authentication required.'
                );
            }

            $currentUser = $user->getUserById(
                $_SESSION['user_id']
            );

            if (!$currentUser ||
                (int)$currentUser['is_enabled'] !== 1 ||
                $currentUser['status'] !== 'Active') {

                errorResponse(403, 'Access denied.');
            }

            response(200, [
                'success' => true,
                'data' => safeUserData($currentUser)
            ]);

            break;


        // LOGOUT
        case 'logout':

            if ($method !== 'POST') {
                header('Allow: POST');
                errorResponse(405, 'Method not allowed.');
            }

            if (!isset($_SESSION['user_id'])) {

                errorResponse(
                    401,
                    'Authentication required.'
                );
            }

            // Remove session variables
            $_SESSION = [];

            // Remove session cookie
            if (ini_get('session.use_cookies')) {

                $params = session_get_cookie_params();

                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }

            // Destroy session
            session_destroy();

            response(200, [
                'success' => true,
                'message' => 'Logout successful.'
            ]);

            break;


        // Invalid action
        default:

            errorResponse(
                400,
                'Invalid authentication action.'
            );
    }

} catch (PDOException $e) {

    if (($e->errorInfo[1] ?? null) == 1062) {
        errorResponse(409, 'Account details already exist.');
    }

    error_log($e->getMessage());

    errorResponse(500, 'Database operation failed.');

} catch (Throwable $e) {

    error_log($e->getMessage());

    errorResponse(500, 'Internal server error.');
}