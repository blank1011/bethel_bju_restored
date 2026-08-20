<?php
require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'];
    $year = $_POST['year'];
    $year_id = $_POST['year_id'];
    $category = $_POST['category'];
    
    try {
        // Get all categories data
        $categories = ['Reading', 'Spelling', 'Grammar', 'Science', 'Civics'];
        $all_data = [];
        $total_orders = 0;
        $total_books = 0;
        
        foreach($categories as $cat) {
            $query = "SELECT * FROM books WHERE academic_year_id = :year_id AND category = :category ORDER BY grade, book_name";
            $stmt = $pdo->prepare($query);
            $stmt->execute(['year_id' => $year_id, 'category' => $cat]);
            $books = $stmt->fetchAll();
            
            $cat_total = 0;
            foreach($books as $book) {
                $total_books++;
                if($book['order_total'] > 0) {
                    $cat_total += $book['order_total'];
                    $total_orders += $book['order_total'];
                }
            }
            
            $all_data[$cat] = [
                'books' => $books,
                'total' => $cat_total
            ];
        }
        
        // Function to format grade
        function formatGrade($grade) {
            if (is_numeric($grade)) {
                return 'Grade ' . $grade;
            }
            switch($grade) {
                case 'Highschool':
                    return 'High School (9-12)';
                case '1-2':
                    return 'Grades 1-2';
                case '3-4':
                    return 'Grades 3-4';
                case '5-6':
                    return 'Grades 5-6';
                case '7-8':
                    return 'Grades 7-8';
                case '8-9':
                    return 'Grades 8-9';
                case '9-10':
                    return 'Grades 9-10';
                case '10-12':
                    return 'Grades 10-12';
                case '11-12':
                    return 'Grades 11-12';
                default:
                    return $grade;
            }
        }
        
        // Set headers to force download
        $filename = 'export_' . $type . '_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Open output stream
        $fp = fopen('php://output', 'w');
        
        // Add UTF-8 BOM for Excel compatibility
        fputs($fp, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
        
        if ($type === 'full') {
            // Full Inventory Export
            fputcsv($fp, ['BJU Books - Full Inventory Report']);
            fputcsv($fp, ['Academic Year: ' . $year]);
            fputcsv($fp, ['Generated: ' . date('F d, Y g:i A')]);
            fputcsv($fp, []);
            fputcsv($fp, ['Summary']);
            fputcsv($fp, ['Total Books to Order', $total_orders]);
            fputcsv($fp, ['Total Book Titles', $total_books]);
            fputcsv($fp, []);
            
            foreach($all_data as $cat => $data) {
                if(count($data['books']) > 0) {
                    fputcsv($fp, [$cat . ' Department']);
                    fputcsv($fp, ['Book Name', 'Edition', 'Grade', 'Start Quantity', 'Good Condition', 'Damaged', 'Lost', 'In Storage', 'Total Have', 'Students Needed', 'Order Total']);
                    
                    foreach($data['books'] as $book) {
                        fputcsv($fp, [
                            $book['book_name'],
                            $book['edition'],
                            formatGrade($book['grade']),
                            $book['start_quantity'],
                            $book['good_condition'],
                            $book['damaged'],
                            $book['lost'],
                            $book['in_storage'],
                            $book['total_books_have'],
                            $book['students_needed'],
                            $book['order_total']
                        ]);
                    }
                    fputcsv($fp, []);
                }
            }
        } 
        elseif ($type === 'orders') {
            // Order Summary Export (What to Buy)
            fputcsv($fp, ['BJU Books - Order Summary (What to Buy)']);
            fputcsv($fp, ['Academic Year: ' . $year]);
            fputcsv($fp, ['Generated: ' . date('F d, Y g:i A')]);
            fputcsv($fp, []);
            fputcsv($fp, ['Summary']);
            fputcsv($fp, ['Total Books to Order', $total_orders]);
            fputcsv($fp, ['Total Book Titles', $total_books]);
            fputcsv($fp, []);
            fputcsv($fp, ['ORDER LIST - Books to Purchase']);
            fputcsv($fp, ['Category', 'Book Name', 'Edition', 'Grade', 'Students', 'Available', 'Quantity to Order', 'Notes']);
            
            foreach($all_data as $cat => $data) {
                foreach($data['books'] as $book) {
                    if($book['order_total'] > 0) {
                        $notes = '';
                        if($book['damaged'] > 0) {
                            $notes .= $book['damaged'] . ' damaged, ';
                        }
                        if($book['lost'] > 0) {
                            $notes .= $book['lost'] . ' lost, ';
                        }
                        if($book['in_storage'] > 0) {
                            $notes .= $book['in_storage'] . ' in storage';
                        }
                        $notes = trim($notes, ', ');
                        
                        fputcsv($fp, [
                            $cat,
                            $book['book_name'],
                            $book['edition'],
                            formatGrade($book['grade']),
                            $book['students_needed'],
                            $book['total_books_have'],
                            $book['order_total'],
                            $notes
                        ]);
                    }
                }
            }
        }
        elseif ($type === 'damaged') {
            // Damaged/Lost Report Export
            $total_damaged = 0;
            $total_lost = 0;
            
            foreach($all_data as $data) {
                foreach($data['books'] as $book) {
                    $total_damaged += $book['damaged'];
                    $total_lost += $book['lost'];
                }
            }
            
            fputcsv($fp, ['BJU Books - Damaged & Lost Report']);
            fputcsv($fp, ['Academic Year: ' . $year]);
            fputcsv($fp, ['Generated: ' . date('F d, Y g:i A')]);
            fputcsv($fp, []);
            fputcsv($fp, ['Summary']);
            fputcsv($fp, ['Total Damaged Books', $total_damaged]);
            fputcsv($fp, ['Total Lost Books', $total_lost]);
            fputcsv($fp, ['Total Loss', $total_damaged + $total_lost]);
            fputcsv($fp, []);
            fputcsv($fp, ['DAMAGED/LOST BOOKS DETAILS']);
            fputcsv($fp, ['Category', 'Book Name', 'Edition', 'Grade', 'Damaged', 'Lost', 'Total Loss', 'Condition Notes']);
            
            foreach($all_data as $cat => $data) {
                foreach($data['books'] as $book) {
                    if($book['damaged'] > 0 || $book['lost'] > 0) {
                        fputcsv($fp, [
                            $cat,
                            $book['book_name'],
                            $book['edition'],
                            formatGrade($book['grade']),
                            $book['damaged'],
                            $book['lost'],
                            $book['damaged'] + $book['lost'],
                            $book['condition_notes']
                        ]);
                    }
                }
            }
        }
        
        fclose($fp);
        exit;
        
    } catch(Exception $e) {
        error_log("Excel export error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
?>