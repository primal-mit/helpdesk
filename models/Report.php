<?php

class Report {
    private $conn;

    public function __construct() {
        $database = new Database();
        $this->conn = $database->connect();
    }


    // Tickets created in the period
    public function countCreated($start, $end) {
        $query = "SELECT COUNT(*) FROM tickets
                  WHERE created_at >= :start AND created_at < :end";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }


    // Tickets that reached Resolved or Closed in the period (each ticket counted once)
    public function countCompleted($start, $end) {
        $query = "SELECT COUNT(DISTINCT ticket_id) FROM status_history
                  WHERE new_status IN ('Resolved', 'Closed')
                  AND changed_at >= :start AND changed_at < :end";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }


    // Tickets that are not Resolved or Closed right now
    public function countUnresolved() {
        $query = "SELECT COUNT(*) FROM tickets
                  WHERE status NOT IN ('Resolved', 'Closed')";

        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    // Tickets that are open
    public function countUnassigned($start, $end) {
        $query = "SELECT COUNT(*) FROM tickets
                  WHERE agent_id is null
                  AND created_at >= :start AND created_at < :end";

        $stmt = $this->conn->prepare($query);        
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }



    // Tickets created in the period, grouped by category
    public function createdByCategory($start, $end) {
        $query = "SELECT c.name AS label, COUNT(*) AS total
                  FROM tickets t
                  JOIN categories c ON c.id = t.category_id
                  WHERE t.created_at >= :start AND t.created_at < :end
                  GROUP BY c.id, c.name
                  ORDER BY total DESC";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    // Tickets created in the period, grouped by priority
    public function createdByPriority($start, $end) {
        $query = "SELECT priority AS label, COUNT(*) AS total
                  FROM tickets
                  WHERE created_at >= :start AND created_at < :end
                  GROUP BY priority
                  ORDER BY total DESC";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    // Tickets created in the period, grouped by their current status
    public function createdByStatus($start, $end) {
        $query = "SELECT status AS label, COUNT(*) AS total
                  FROM tickets
                  WHERE created_at >= :start AND created_at < :end
                  GROUP BY status
                  ORDER BY total DESC";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    // Tickets created in the period, grouped by assigned agent (agent workload)
    public function createdByAgent($start, $end) {
        $query = "SELECT CONCAT(u.first_name, ' ', u.last_name) AS label, COUNT(*) AS total
                  FROM tickets t
                  JOIN users u ON u.id = t.agent_id
                  WHERE t.created_at >= :start AND t.created_at < :end
                  GROUP BY u.id, u.first_name, u.last_name
                  ORDER BY total DESC";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start', $start);
        $stmt->bindParam(':end', $end);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

}
?>