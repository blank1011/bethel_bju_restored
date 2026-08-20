<?php
require_once '../config/database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $id = isset($_POST['id']) ? $_POST['id'] : null;
        $total_lost_damaged = isset($_POST['total_lost_damaged']) ? $_POST['total_lost_damaged'] : 0;
        $total_books_have = isset($_POST['total_books_have']) ? $_POST['total_books_have'] : 0;
        $order_total = isset($_POST['order_total']) ? $_POST['order_total'] : 0;
        
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'Missing book ID']);
            exit;
        }
        
        $sql = "UPDATE books SET 
                total_lost_damaged = :total_lost_damaged,
                total_books_have = :total_books_have,
                order_total = :order_total 
                WHERE id = :id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'total_lost_damaged' => $total_lost_damaged,
            'total_books_have' => $total_books_have,
            'order_total' => $order_total,
            'id' => $id
        ]);
        
        echo json_encode(['success' => true]);
        
    } catch(Exception $e) {
        error_log("Error in update_calculations.php: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
?>