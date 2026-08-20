<?php
require_once '../config/database.php';

// Try to load DomPDF
$dompdf_loaded = false;
if (file_exists('../vendor/autoload.php')) {
    require_once '../vendor/autoload.php';
    $dompdf_loaded = true;
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'];
    $year = $_POST['year'];
    $category = $_POST['category'];
    $year_id = $_POST['year_id'];
    
    try {
        // Create reports directory if it doesn't exist
        if (!is_dir('../reports')) {
            mkdir('../reports', 0777, true);
        }
        
        // Function to format grade for display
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
        
        // Generate HTML content based on report type
        $html = '<!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>BJU Books Report - ' . $year . '</title>
            <style>
                * {
                    margin: 0;
                    padding: 0;
                    box-sizing: border-box;
                }
                body {
                    font-family: "Helvetica Neue", Arial, sans-serif;
                    padding: 40px;
                    color: #333;
                }
                .header {
                    text-align: center;
                    margin-bottom: 30px;
                    padding-bottom: 20px;
                    border-bottom: 3px solid #3b82f6;
                }
                .header h1 {
                    color: #1e293b;
                    font-size: 28px;
                    margin-bottom: 10px;
                }
                .header .subtitle {
                    color: #64748b;
                    font-size: 14px;
                }
                .summary {
                    display: flex;
                    justify-content: space-between;
                    margin-bottom: 30px;
                    gap: 20px;
                }
                .summary-card {
                    background: #f8fafc;
                    padding: 15px;
                    border-radius: 12px;
                    flex: 1;
                    text-align: center;
                    border-left: 4px solid #3b82f6;
                }
                .summary-card h3 {
                    font-size: 24px;
                    color: #1e293b;
                    margin-bottom: 5px;
                }
                .summary-card p {
                    color: #64748b;
                    font-size: 12px;
                }
                .category-section {
                    margin-bottom: 40px;
                    page-break-inside: avoid;
                }
                .category-title {
                    background: #3b82f6;
                    color: white;
                    padding: 12px 20px;
                    border-radius: 10px;
                    margin-bottom: 15px;
                    font-size: 18px;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 20px;
                }
                th {
                    background: #f1f5f9;
                    padding: 10px;
                    text-align: left;
                    font-size: 12px;
                    font-weight: 600;
                    border-bottom: 2px solid #e2e8f0;
                }
                td {
                    padding: 8px 10px;
                    border-bottom: 1px solid #e2e8f0;
                    font-size: 11px;
                }
                .order-positive {
                    color: #dc2626;
                    font-weight: bold;
                }
                .order-negative {
                    color: #16a34a;
                    font-weight: bold;
                }
                .grade-badge {
                    display: inline-block;
                    padding: 2px 8px;
                    border-radius: 12px;
                    font-size: 10px;
                    font-weight: 600;
                }
                .grade-elementary {
                    background: #3b82f6;
                    color: white;
                }
                .grade-middle {
                    background: #f59e0b;
                    color: white;
                }
                .grade-high {
                    background: #ef4444;
                    color: white;
                }
                .grade-multi {
                    background: #10b981;
                    color: white;
                }
                .footer {
                    margin-top: 40px;
                    padding-top: 20px;
                    text-align: center;
                    border-top: 1px solid #e2e8f0;
                    font-size: 10px;
                    color: #94a3b8;
                }
                @media print {
                    body {
                        padding: 20px;
                    }
                }
            </style>
        </head>
        <body>';
        
        if($type === 'full') {
            // Full Inventory Report
            $html .= '
            <div class="header">
                <h1>📚 BJU Books - Complete Inventory Report</h1>
                <div class="subtitle">Academic Year: ' . $year . ' | Generated: ' . date('F d, Y') . '</div>
            </div>
            
            <div class="summary">
                <div class="summary-card">
                    <h3>' . number_format($total_orders) . '</h3>
                    <p>Total Books to Order</p>
                </div>
                <div class="summary-card">
                    <h3>' . number_format($total_books) . '</h3>
                    <p>Total Book Titles</p>
                </div>
                <div class="summary-card">
                    <h3>' . $year . '</h3>
                    <p>Academic Year</p>
                </div>
            </div>';
            
            foreach($all_data as $cat => $data) {
                if(count($data['books']) > 0) {
                    $html .= '
                    <div class="category-section">
                        <div class="category-title">' . $cat . ' Department</div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Book Name</th>
                                    <th>Edition</th>
                                    <th>Grade</th>
                                    <th>Start</th>
                                    <th>Damaged</th>
                                    <th>Lost</th>
                                    <th>Storage</th>
                                    <th>Students</th>
                                    <th>Order</th>
                                </tr>
                            </thead>
                            <tbody>';
                    
                    foreach($data['books'] as $book) {
                        $order_class = $book['order_total'] > 0 ? 'order-positive' : ($book['order_total'] < 0 ? 'order-negative' : '');
                        $order_text = $book['order_total'] > 0 ? '+' . $book['order_total'] : $book['order_total'];
                        $formatted_grade = formatGrade($book['grade']);
                        
                        $html .= '
                                <tr>
                                    <td>' . htmlspecialchars($book['book_name']) . '</td>
                                    <td>' . htmlspecialchars($book['edition']) . '</td>
                                    <td>' . htmlspecialchars($formatted_grade) . '</td>
                                    <td>' . $book['start_quantity'] . '</td>
                                    <td>' . $book['damaged'] . '</td>
                                    <td>' . $book['lost'] . '</td>
                                    <td>' . $book['in_storage'] . '</td>
                                    <td>' . $book['students_needed'] . '</td>
                                    <td class="' . $order_class . '">' . $order_text . '</td>
                                </tr>';
                    }
                    
                    $html .= '
                            </tbody>
                        </table>
                    </div>';
                }
            }
        } 
        elseif($type === 'orders') {
            // Order Summary (What to Buy) - NO PRICES
            $html .= '
            <div class="header">
                <h1>🛒 Book Order Summary</h1>
                <div class="subtitle">What to Order for ' . $year . ' | Generated: ' . date('F d, Y') . '</div>
            </div>
            
            <div class="summary">
                <div class="summary-card">
                    <h3>' . number_format($total_orders) . '</h3>
                    <p>Total Books to Order</p>
                </div>
                <div class="summary-card">
                    <h3>' . number_format($total_books) . '</h3>
                    <p>Total Book Titles</p>
                </div>
                <div class="summary-card">
                    <h3>BJU Press</h3>
                    <p>Contact for pricing</p>
                </div>
            </div>';
            
            foreach($all_data as $cat => $data) {
                $has_orders = false;
                foreach($data['books'] as $book) {
                    if($book['order_total'] > 0) {
                        $has_orders = true;
                        break;
                    }
                }
                
                if($has_orders) {
                    $html .= '
                    <div class="category-section">
                        <div class="category-title">' . $cat . ' - Books to Order</div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Book Name</th>
                                    <th>Edition</th>
                                    <th>Grade</th>
                                    <th>Students</th>
                                    <th>Available</th>
                                    <th style="background: #dc2626; color: white;">Quantity to Order</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>';
                    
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
                            $formatted_grade = formatGrade($book['grade']);
                            
                            $html .= '
                                <tr>
                                    <td>' . htmlspecialchars($book['book_name']) . '</td>
                                    <td>' . htmlspecialchars($book['edition']) . '</td>
                                    <td>' . htmlspecialchars($formatted_grade) . '</td>
                                    <td>' . $book['students_needed'] . '</td>
                                    <td>' . $book['total_books_have'] . '</td>
                                    <td class="order-positive" style="background: #fee2e2; font-weight: bold; font-size: 14px;">' . $book['order_total'] . '</td>
                                    <td>' . htmlspecialchars($notes) . '</td>
                                </tr>';
                        }
                    }
                    
                    $html .= '
                            </tbody>
                        </table>
                    </div>';
                }
            }
        }
        elseif($type === 'damaged') {
            // Damaged/Lost Report
            $total_damaged = 0;
            $total_lost = 0;
            
            foreach($all_data as $data) {
                foreach($data['books'] as $book) {
                    $total_damaged += $book['damaged'];
                    $total_lost += $book['lost'];
                }
            }
            
            $html .= '
            <div class="header">
                <h1>⚠️ Damaged & Lost Books Report</h1>
                <div class="subtitle">' . $year . ' | Generated: ' . date('F d, Y') . '</div>
            </div>
            
            <div class="summary">
                <div class="summary-card" style="border-left-color: #dc2626;">
                    <h3 style="color: #dc2626;">' . number_format($total_damaged) . '</h3>
                    <p>Damaged Books</p>
                </div>
                <div class="summary-card" style="border-left-color: #f59e0b;">
                    <h3 style="color: #f59e0b;">' . number_format($total_lost) . '</h3>
                    <p>Lost Books</p>
                </div>
                <div class="summary-card" style="border-left-color: #ef4444;">
                    <h3 style="color: #ef4444;">' . number_format($total_damaged + $total_lost) . '</h3>
                    <p>Total Loss</p>
                </div>
            </div>';
            
            foreach($all_data as $cat => $data) {
                $has_damaged = false;
                foreach($data['books'] as $book) {
                    if($book['damaged'] > 0 || $book['lost'] > 0) {
                        $has_damaged = true;
                        break;
                    }
                }
                
                if($has_damaged) {
                    $html .= '
                    <div class="category-section">
                        <div class="category-title">' . $cat . ' - Damaged/Lost Books</div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Book Name</th>
                                    <th>Grade</th>
                                    <th style="background: #dc2626; color: white;">Damaged</th>
                                    <th style="background: #f59e0b; color: white;">Lost</th>
                                    <th>Total Loss</th>
                                    <th>Condition Notes / Details</th>
                                </tr>
                            </thead>
                            <tbody>';
                    
                    foreach($data['books'] as $book) {
                        if($book['damaged'] > 0 || $book['lost'] > 0) {
                            $total_loss = $book['damaged'] + $book['lost'];
                            $formatted_grade = formatGrade($book['grade']);
                            $html .= '
                                <tr>
                                    <td>' . htmlspecialchars($book['book_name']) . '</td>
                                    <td>' . htmlspecialchars($formatted_grade) . '</td>
                                    <td style="background: #fee2e2; text-align: center; font-weight: bold;">' . $book['damaged'] . '</td>
                                    <td style="background: #fef3c7; text-align: center; font-weight: bold;">' . $book['lost'] . '</td>
                                    <td class="order-positive">' . $total_loss . '</td>
                                    <td>' . htmlspecialchars($book['condition_notes']) . '</td>
                                </tr>';
                        }
                    }
                    
                    $html .= '
                            </tbody>
                        </table>
                    </div>';
                }
            }
        }
        
        $html .= '
            <div class="footer">
                <p>BJU Books Management System | Generated on ' . date('l, F j, Y g:i A') . '</p>
                <p>For pricing and ordering, please contact BJU Press or your local distributor.</p>
                <p style="margin-top: 10px;"><strong>Note:</strong> Please review quantities before placing your order.</p>
            </div>
        </body>
        </html>';
        
        // If DomPDF is available, generate PDF, otherwise save as HTML
        if ($dompdf_loaded && class_exists('Dompdf\Dompdf')) {
            $dompdf = new Dompdf\Dompdf();
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            
            $filename = 'report_' . $type . '_' . date('Y-m-d_His') . '.pdf';
            $output_path = '../reports/' . $filename;
            file_put_contents($output_path, $dompdf->output());
            
            echo json_encode(['success' => true, 'filename' => $filename]);
        } else {
            // Save as HTML instead
            $filename = 'report_' . $type . '_' . date('Y-m-d_His') . '.html';
            $output_path = '../reports/' . $filename;
            file_put_contents($output_path, $html);
            
            echo json_encode(['success' => true, 'filename' => $filename]);
        }
        
    } catch(Exception $e) {
        error_log("Report generation error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
?>