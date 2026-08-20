<?php
require_once '../config/database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $id = isset($_POST['id']) ? $_POST['id'] : null;
        $field = isset($_POST['field']) ? $_POST['field'] : null;
        $value = isset($_POST['value']) ? $_POST['value'] : null;
        
        if (!$id || !$field) {
            echo json_encode(['success' => false, 'error' => 'Missing required fields']);
            exit;
        }
        
        // Validate field to prevent SQL injection
        $allowed_fields = [
            'book_name', 'edition', 'grade', 'start_quantity', 'end_quantity', 
            'good_condition', 'damaged', 'lost', 'in_storage', 'students_needed',
            'condition_notes', 'isbn', 'copyright_year'
        ];
        
        if (!in_array($field, $allowed_fields)) {
            echo json_encode(['success' => false, 'error' => 'Invalid field']);
            exit;
        }
        
        // Update the field
        $sql = "UPDATE books SET $field = :value WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['value' => $value, 'id' => $id]);
        
        // Recalculate totals if this is an inventory field
        $inventory_fields = ['start_quantity', 'damaged', 'lost', 'in_storage', 'students_needed', 'good_condition'];
        if (in_array($field, $inventory_fields)) {
            // Get current book data
            $book_query = "SELECT start_quantity, damaged, lost, in_storage, students_needed FROM books WHERE id = :id";
            $book_stmt = $pdo->prepare($book_query);
            $book_stmt->execute(['id' => $id]);
            $book = $book_stmt->fetch();
            
            if ($book) {
                $total_lost_damaged = $book['damaged'] + $book['lost'];
                $total_books_have = $book['start_quantity'] + $book['in_storage'] - $total_lost_damaged;
                $order_total = $book['students_needed'] - $total_books_have;
                
                $update_sql = "UPDATE books SET 
                    total_lost_damaged = :total_lost_damaged,
                    total_books_have = :total_books_have,
                    order_total = :order_total
                    WHERE id = :id";
                
                $update_stmt = $pdo->prepare($update_sql);
                $update_stmt->execute([
                    'total_lost_damaged' => $total_lost_damaged,
                    'total_books_have' => $total_books_have,
                    'order_total' => $order_total,
                    'id' => $id
                ]);
            }
        }
        
        echo json_encode(['success' => true]);
        
    } catch(Exception $e) {
        error_log("Error in update_book.php: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
?>