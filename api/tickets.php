<?php
session_start();

header('Content-Type: application/json');

require_once __DIR__ . '/../models/Database.php';
require_once __DIR__ . '/../models/Ticket.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Category.php';
require_once __DIR__ . '/../models/StatusHistory.php';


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


// Read JSON request body
function getRequestData() {
    $data = json_decode(
        file_get_contents('php://input'), true
    );

    if (!is_array($data)) {
        errorResponse(400, 'Invalid JSON request.');
    }

    return $data;
}


// Validate ID
function validateId($id) {
    $result = filter_var(
        $id,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($result === false) {
        errorResponse(400, 'Invalid ID.');
    }

    return $result;
}


// Validate ticket creation data
function validateTicketData($data) {

    $fields = [
        'subject',
        'description',
        'priority'
    ];

    foreach ($fields as $field) {

        if (!isset($data[$field]) ||
            !is_string($data[$field]) ||
            trim($data[$field]) === '') {

            errorResponse(400, "$field is required.");
        }

        $data[$field] = trim($data[$field]);
    }

    // Validate category
    $data['category_id'] = validateId(
        $data['category_id'] ?? null
    );

    $category = new Category();

    if (!$category->getCategoryById(
        $data['category_id']
    )) {
        errorResponse(400, 'Invalid category.');
    }

    // Validate priority
    $priorities = ['Low', 'Medium', 'High'];

    if (!in_array(
        $data['priority'], $priorities, true
    )) {
        errorResponse(400, 'Invalid ticket priority.');
    }

    return $data;
}


// Check permission to access a ticket
function checkTicketAccess($ticket, $userId, $role) {

    if ($role === 'Administrator') {
        return;
    }

    if ($role === 'Agent' &&
        (int)$ticket['agent_id'] === $userId) {
        return;
    }

    if ($role === 'Requester' &&
        (int)$ticket['requester_id'] === $userId) {
        return;
    }

    errorResponse(403, 'Access denied.');
}


// Check authentication
if (!isset($_SESSION['user_id'])) {
    errorResponse(401, 'Authentication required.');
}


try {

    $ticket = new Ticket();
    $user = new User();

    $userId = (int)$_SESSION['user_id'];

    $currentUser = $user->getUserById($userId);

    // Check current account
    if (!$currentUser ||
        (int)$currentUser['is_enabled'] !== 1 ||
        $currentUser['status'] !== 'Active') {

        errorResponse(403, 'Access denied.');
    }

    $role = $currentUser['role'];

    if (!in_array($role, [
        'Administrator',
        'Agent',
        'Requester'
    ], true)) {
        errorResponse(403, 'Access denied.');
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $id = $_GET['id'] ?? null;

    if ($id !== null) {
        $id = validateId($id);
    }

    unset($_SESSION['error']);

    switch ($method) {

        // RETRIEVE TICKETS
        case 'GET':

            // Retrieve a specific ticket
            if ($id !== null) {

                $result = $ticket->getTicket($id);

                if (!$result) {
                    errorResponse(404, 'Ticket not found.');
                }

                checkTicketAccess(
                    $result, $userId, $role
                );

                // Retrieve status history
                if (($_GET['history'] ?? '') === '1') {

                    $statusHistory = new StatusHistory();

                    $history = $statusHistory
                        ->getHistoryByTicket($id);

                    response(200, [
                        'success' => true,
                        'data' => $history
                    ]);
                }

                response(200, [
                    'success' => true,
                    'data' => $result
                ]);
            }

            // Optional filters
            $filterStatus = $_GET['status'] ?? '';
            $filterPriority = $_GET['priority'] ?? '';
            $filterCategory = $_GET['category_id'] ?? '';
            $filterFromDate = $_GET['from_date'] ?? '';
            $filterToDate = $_GET['to_date'] ?? '';

            $statuses = [
                'Open',
                'Assigned',
                'In Progress',
                'Resolved',
                'Closed'
            ];

            if ($filterStatus !== '' &&
                !in_array($filterStatus, $statuses, true)) {

                errorResponse(400, 'Invalid status.');
            }

            if ($filterPriority !== '' &&
                !in_array($filterPriority, [
                    'Low', 'Medium', 'High'
                ], true)) {

                errorResponse(400, 'Invalid priority.');
            }

            if ($filterCategory !== '') {
                $filterCategory = validateId(
                    $filterCategory
                );
            }

            $filterRequester = '';
            $filterAgent = '';

            // Restrict tickets based on user role
            if ($role === 'Requester') {
                $filterRequester = $userId;
            }

            if ($role === 'Agent') {
                $filterAgent = $userId;
            }

            // Pagination
            $page = validateId($_GET['page'] ?? 1);

            $limit = 10;
            $offset = ($page - 1) * $limit;

            $result = $ticket->getTickets(
                '',
                $filterStatus,
                $filterPriority,
                $filterCategory,
                $filterRequester,
                $filterAgent,
                $filterFromDate,
                $filterToDate,
                $limit,
                $offset
            );

            $total = $ticket->countTickets(
                '',
                $filterStatus,
                $filterPriority,
                $filterCategory,
                $filterRequester,
                $filterAgent
            );

            response(200, [
                'success' => true,
                'page' => $page,
                'limit' => $limit,
                'total' => (int)$total,
                'data' => $result
            ]);

            break;


        // CREATE TICKET
        case 'POST':

            $data = validateTicketData(
                getRequestData()
            );

            // Use authenticated user as requester
            $requesterId = $userId;

            // Attachment upload excluded from API
            $attachment = '';

            $newTicketId = $ticket->createTicket(
                $requesterId,
                $data['category_id'],
                $data['subject'],
                $data['description'],
                $data['priority'],
                $attachment
            );

            if (!$newTicketId) {
                errorResponse(
                    500, 'Failed to create ticket.'
                );
            }

            response(201, [
                'success' => true,
                'message' => 'Ticket created successfully.',
                'ticket_id' => (int)$newTicketId
            ]);

            break;


        // UPDATE TICKET
        case 'PATCH':

            if ($id === null) {
                errorResponse(400, 'Ticket ID is required.');
            }

            $existingTicket = $ticket->getTicket($id);

            if (!$existingTicket) {
                errorResponse(404, 'Ticket not found.');
            }

            checkTicketAccess(
                $existingTicket, $userId, $role
            );

            $action = $_GET['action'] ?? '';

            $data = getRequestData();

            $oldStatus = $existingTicket['status'];

            $notes = $data['notes'] ?? '';

            if (!is_string($notes)) {
                errorResponse(400, 'Invalid notes.');
            }

            // Prevent modifying closed tickets
            if ($oldStatus === 'Closed') {
                errorResponse(
                    409, 'Ticket is already closed.'
                );
            }


            // ASSIGN AN AGENT
            if ($action === 'assign') {

                if ($role !== 'Administrator') {
                    errorResponse(403, 'Access denied.');
                }

                if ($oldStatus !== 'Open') {
                    errorResponse(
                        409,
                        'Only open tickets can be assigned.'
                    );
                }

                $agentId = validateId(
                    $data['agent_id'] ?? null
                );

                $agent = $user->getUserById($agentId);

                // Validate selected agent
                if (!$agent ||
                    $agent['role'] !== 'Agent' ||
                    $agent['status'] !== 'Active' ||
                    (int)$agent['is_enabled'] !== 1) {

                    errorResponse(400, 'Invalid agent.');
                }

                $result = $ticket->assignAnAgent(
                    $id,
                    $agentId,
                    $userId,
                    $oldStatus,
                    $notes
                );

                if (!$result) {
                    errorResponse(
                        500,
                        'Agent assignment or history recording failed.'
                    );
                }

                response(200, [
                    'success' => true,
                    'message' => 'Agent assigned successfully.',
                    'ticket_id' => $id,
                    'agent_id' => $agentId,
                    'status' => 'Assigned'
                ]);
            }


            // UPDATE TICKET STATUS
            if ($action === 'status') {

                $newStatus = $data['status'] ?? '';

                switch ($newStatus) {

                    case 'In Progress':

                        if ($role !== 'Agent') {
                            errorResponse(
                                403, 'Access denied.'
                            );
                        }

                        if ($oldStatus !== 'Assigned') {
                            errorResponse(
                                409,
                                'Ticket must be assigned first.'
                            );
                        }

                        break;


                    case 'Resolved':

                        if (!in_array($role, [
                            'Administrator', 'Agent'
                        ], true)) {

                            errorResponse(
                                403, 'Access denied.'
                            );
                        }

                        if ($oldStatus === 'Resolved') {
                            errorResponse(
                                409,
                                'Ticket is already resolved.'
                            );
                        }

                        break;


                    case 'Closed':

                        if (!in_array($role, [
                            'Administrator', 'Requester'
                        ], true)) {

                            errorResponse(
                                403, 'Access denied.'
                            );
                        }

                        break;


                    default:

                        errorResponse(
                            400, 'Invalid ticket status.'
                        );
                }

                $result = $ticket->updateStatus(
                    $id,
                    $userId,
                    $oldStatus,
                    $newStatus,
                    $notes
                );

                if (!$result) {
                    errorResponse(
                        500,
                        'Status update or history recording failed.'
                    );
                }

                response(200, [
                    'success' => true,
                    'message' => 'Ticket status updated successfully.',
                    'ticket_id' => $id,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus
                ]);
            }

            errorResponse(400, 'Invalid action.');

            break;


        // Unsupported HTTP method
        default:

            header('Allow: GET, POST, PATCH');

            errorResponse(405, 'Method not allowed.');
    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    errorResponse(500, 'Internal server error.');
}