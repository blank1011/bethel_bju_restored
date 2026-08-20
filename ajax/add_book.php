<?php
require_once '../config/database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Debug: Log received data
        error_log("Received POST data: " . print_r($_POST, true));
        
        // Get book name (either from dropdown or custom)
        $book_name = isset($_POST['book_name']) ? $_POST['book_name'] : '';
        if (isset($_POST['custom_book_name']) && !empty($_POST['custom_book_name'])) {
            $book_name = $_POST['custom_book_name'];
        }
        
        // Validate book name is not empty
        if (empty($book_name)) {
            echo json_encode(['success' => false, 'error' => 'Book name is required']);
            exit;
        }
        
        $sql = "INSERT INTO books (
            academic_year_id, category, book_name, edition, grade, isbn, 
            book_type, is_consumable, start_quantity, end_quantity, 
            good_condition, condition_notes, damaged, lost, in_storage, students_needed
        ) VALUES (
            :academic_year_id, :category, :book_name, :edition, :grade, :isbn,
            'textbook', FALSE, :start_quantity, :end_quantity,
            :good_condition, :condition_notes, :damaged, :lost, :in_storage, :students_needed
        )";
        
        $stmt = $pdo->prepare($sql);
        
        // Prepare values with defaults
        $academic_year_id = isset($_POST['academic_year_id']) ? $_POST['academic_year_id'] : null;
        $category = isset($_POST['category']) ? $_POST['category'] : 'Reading';
        $edition = isset($_POST['edition']) ? $_POST['edition'] : '';
        $grade = isset($_POST['grade']) ? $_POST['grade'] : 0;
        $isbn = isset($_POST['isbn']) ? $_POST['isbn'] : '';
        $start_quantity = isset($_POST['start_quantity']) ? $_POST['start_quantity'] : 0;
        $end_quantity = isset($_POST['end_quantity']) ? $_POST['end_quantity'] : 0;
        $good_condition = isset($_POST['good_condition']) ? $_POST['good_condition'] : 0;
        $condition_notes = isset($_POST['condition_notes']) ? $_POST['condition_notes'] : '';
        $damaged = isset($_POST['damaged']) ? $_POST['damaged'] : 0;
        $lost = isset($_POST['lost']) ? $_POST['lost'] : 0;
        $in_storage = isset($_POST['in_storage']) ? $_POST['in_storage'] : 0;
        $students_needed = isset($_POST['students_needed']) ? $_POST['students_needed'] : 0;
        
        $stmt->execute([
            'academic_year_id' => $academic_year_id,
            'category' => $category,
            'book_name' => $book_name,
            'edition' => $edition,
            'grade' => $grade,
            'isbn' => $isbn,
            'start_quantity' => $start_quantity,
            'end_quantity' => $end_quantity,
            'good_condition' => $good_condition,
            'condition_notes' => $condition_notes,
            'damaged' => $damaged,
            'lost' => $lost,
            'in_storage' => $in_storage,
            'students_needed' => $students_needed
        ]);
        
        $book_id = $pdo->lastInsertId();
        
        // Update calculated fields
        $total_lost_damaged = $damaged + $lost;
        $total_books_have = $start_quantity + $in_storage - $total_lost_damaged;
        $order_total = $students_needed - $total_books_have;
        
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
            'id' => $book_id
        ]);
        
        echo json_encode(['success' => true, 'message' => 'Book added successfully', 'id' => $book_id]);
        
    } catch(Exception $e) {
        error_log("Error in add_book.php: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
?>