<?php
require_once 'config/database.php';
session_start();

// Check if tour has been shown
$show_tour = !isset($_COOKIE['tour_completed']) || $_COOKIE['tour_completed'] != 'yes';

// Handle year change
if (isset($_GET['change_year'])) {
    $pdo->prepare("UPDATE academic_years SET is_active = 0")->execute();
    $pdo->prepare("UPDATE academic_years SET is_active = 1 WHERE id = ?")->execute([$_GET['change_year']]);
    header("Location: index.php");
    exit;
}

// Handle adding new year
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_year') {
    $year_name = $_POST['year_name'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    
    // Check if year already exists
    $check = $pdo->prepare("SELECT id FROM academic_years WHERE year_name = ?");
    $check->execute([$year_name]);
    if(!$check->fetch()) {
        $stmt = $pdo->prepare("INSERT INTO academic_years (year_name, start_date, end_date, is_active) VALUES (?, ?, ?, 0)");
        $stmt->execute([$year_name, $start_date, $end_date]);
        $_SESSION['message'] = "Year added successfully!";
    } else {
        $_SESSION['error'] = "Year already exists!";
    }
    header("Location: index.php");
    exit;
}

// Handle deleting year
if (isset($_GET['delete_year'])) {
    $year_id = $_GET['delete_year'];
    // Check if it's the active year
    $check_active = $pdo->prepare("SELECT is_active FROM academic_years WHERE id = ?");
    $check_active->execute([$year_id]);
    $is_active = $check_active->fetchColumn();
    
    if($is_active) {
        $_SESSION['error'] = "Cannot delete the active year. Please activate another year first.";
    } else {
        $stmt = $pdo->prepare("DELETE FROM academic_years WHERE id = ?");
        $stmt->execute([$year_id]);
        $_SESSION['message'] = "Year deleted successfully!";
    }
    header("Location: index.php");
    exit;
}

// Get active year
$active_year_query = "SELECT * FROM academic_years WHERE is_active = 1";
$active_year = $pdo->query($active_year_query)->fetch();

// Get all years for dropdown
$all_years = $pdo->query("SELECT * FROM academic_years ORDER BY year_name DESC")->fetchAll();

// Get category and filters
$category_filter = $_GET['category'] ?? 'Reading';
$search = $_GET['search'] ?? '';
$grade_filter = $_GET['grade'] ?? '';

// Build query
$books_query = "SELECT * FROM books WHERE academic_year_id = :year_id AND category = :category";
$params = ['year_id' => $active_year['id'], 'category' => $category_filter];

if ($search) {
    $books_query .= " AND (book_name LIKE :search OR edition LIKE :search)";
    $params['search'] = "%$search%";
}
if ($grade_filter) {
    $books_query .= " AND grade = :grade";
    $params['grade'] = $grade_filter;
}
$books_query .= " ORDER BY grade, book_name";

$stmt = $pdo->prepare($books_query);
$stmt->execute($params);
$books = $stmt->fetchAll();

// Get categories for stats
$categories = ['Reading', 'Spelling', 'Grammar', 'Science', 'Civics'];
$category_stats = [];
foreach($categories as $cat) {
    $cat_stats_query = "SELECT 
        COUNT(*) as total_books,
        SUM(CASE WHEN order_total > 0 THEN order_total ELSE 0 END) as need_to_order,
        SUM(CASE WHEN order_total < 0 THEN ABS(order_total) ELSE 0 END) as surplus,
        SUM(students_needed) as total_students,
        SUM(damaged + lost) as damaged_lost,
        SUM(in_storage) as in_storage
    FROM books 
    WHERE academic_year_id = :year_id AND category = :category";
    
    $cat_stmt = $pdo->prepare($cat_stats_query);
    $cat_stmt->execute(['year_id' => $active_year['id'], 'category' => $cat]);
    $category_stats[$cat] = $cat_stmt->fetch();
    
    if(!$category_stats[$cat]['total_books']) {
        $category_stats[$cat] = ['need_to_order' => 0, 'surplus' => 0, 'total_students' => 0, 'total_books' => 0, 'damaged_lost' => 0, 'in_storage' => 0];
    }
}

// Get unique grades for filter - handle both numeric and text
$grades = $pdo->prepare("SELECT DISTINCT grade FROM books WHERE academic_year_id = :year_id AND grade IS NOT NULL AND grade != '' 
    ORDER BY 
        CASE 
            WHEN grade REGEXP '^[0-9]+$' THEN CAST(grade AS UNSIGNED)
            WHEN grade = 'Highschool' THEN 100
            WHEN grade LIKE '%-%' THEN 200
            ELSE 300
        END, grade");
$grades->execute(['year_id' => $active_year['id']]);
$grades = $grades->fetchAll();

$colors = [
    'Reading' => ['bg' => '#3b82f6', 'light' => '#eff6ff', 'border' => '#2563eb'],
    'Spelling' => ['bg' => '#10b981', 'light' => '#f0fdf4', 'border' => '#059669'],
    'Grammar' => ['bg' => '#f59e0b', 'light' => '#fffbeb', 'border' => '#d97706'],
    'Science' => ['bg' => '#8b5cf6', 'light' => '#f5f3ff', 'border' => '#7c3aed'],
    'Civics' => ['bg' => '#ef4444', 'light' => '#fef2f2', 'border' => '#dc2626']
];

$icons = [
    'Reading' => 'bi-journal-bookmark-fill',
    'Spelling' => 'bi-spellcheck',
    'Grammar' => 'bi-pencil-square',
    'Science' => 'bi-flask',
    'Civics' => 'bi-building'
];

// Show messages
if(isset($_SESSION['message'])) {
    echo "<script>alert('" . $_SESSION['message'] . "');</script>";
    unset($_SESSION['message']);
}
if(isset($_SESSION['error'])) {
    echo "<script>alert('Error: " . $_SESSION['error'] . "');</script>";
    unset($_SESSION['error']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>BJU Books Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js@10.0.1/dist/css/shepherd.css"/>

    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Cdefs%3E%3ClinearGradient id='grad' x1='0%25' y1='0%25' x2='100%25' y2='100%25'%3E%3Cstop offset='0%25' style='stop-color:%233b82f6;stop-opacity:1' /%3E%3Cstop offset='100%25' style='stop-color:%238b5cf6;stop-opacity:1' /%3E%3C/linearGradient%3E%3C/defs%3E%3Crect width='100' height='100' rx='20' fill='url(%23grad)'/%3E%3Ctext x='30' y='65' font-size='38' fill='white'%3E📖%3C/text%3E%3Ctext x='55' y='65' font-size='24' fill='white' font-family='Arial' font-weight='bold'%3EBJU%3C/text%3E%3C/svg%3E">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7fb;
            overflow-x: hidden;
        }
        
        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            width: 280px;
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            color: white;
            transition: all 0.3s ease;
            z-index: 1000;
            box-shadow: 2px 0 20px rgba(0,0,0,0.1);
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 30px 25px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header h3 {
            font-weight: 700;
            margin: 0;
            background: linear-gradient(135deg, #fff 0%, #a5b4fc 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .sidebar-header p {
            font-size: 0.85rem;
            opacity: 0.7;
            margin: 10px 0 0 0;
        }
        
        .nav-menu {
            padding: 25px;
        }
        
        .nav-section-title {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.5;
            margin-bottom: 15px;
        }
        
        .nav-item {
            margin-bottom: 8px;
        }
        
        .nav-link-custom {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: #cbd5e1;
            text-decoration: none;
            border-radius: 12px;
            transition: all 0.3s ease;
            font-weight: 500;
        }
        
        .nav-link-custom i {
            margin-right: 12px;
            font-size: 1.2rem;
        }
        
        .nav-link-custom:hover {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .nav-link-custom.active {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            box-shadow: 0 4px 15px rgba(59,130,246,0.3);
        }
        
        .year-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 15px;
            margin: 5px 0;
            border-radius: 10px;
            background: rgba(255,255,255,0.05);
            transition: all 0.3s ease;
        }
        
        .year-item:hover {
            background: rgba(255,255,255,0.1);
        }
        
        .year-item.active {
            background: rgba(59,130,246,0.3);
            border-left: 3px solid #3b82f6;
        }
        
        .year-name {
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .year-actions {
            display: flex;
            gap: 5px;
        }
        
        .year-actions a {
            color: #94a3b8;
            text-decoration: none;
            padding: 2px 5px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        
        .year-actions a:hover {
            background: rgba(255,255,255,0.2);
            color: white;
        }
        
        .add-year-btn {
            width: 100%;
            margin-top: 15px;
            padding: 10px;
            background: rgba(255,255,255,0.1);
            border: 1px dashed rgba(255,255,255,0.3);
            border-radius: 10px;
            color: white;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .add-year-btn:hover {
            background: rgba(255,255,255,0.2);
            border-color: white;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 30px 40px;
            min-height: 100vh;
        }
        
        /* Statistics Cards */
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            cursor: pointer;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        /* Table Styles */
        .table-container {
            background: white;
            border-radius: 20px;
            padding: 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        
        .table-header {
            padding: 20px 25px;
            background: white;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .custom-table {
            margin-bottom: 0;
        }
        
        .custom-table thead th {
            background: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 15px;
        }
        
        .custom-table tbody tr:hover {
            background: #f8fafc;
        }
        
        .custom-table td {
            padding: 12px 15px;
            vertical-align: middle;
            color: #334155;
            font-size: 0.9rem;
        }
        
        .editable-cell {
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .editable-cell:hover {
            background: #fef3c7;
            color: #92400e;
        }
        
        .badge-order {
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .badge-order.positive {
            background: #fee2e2;
            color: #dc2626;
        }
        
        .badge-order.negative {
            background: #dcfce7;
            color: #16a34a;
        }
        
        .badge-order.zero {
            background: #e2e8f0;
            color: #475569;
        }
        
        .btn-modern {
            padding: 8px 20px;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border: none;
            color: white;
        }
        
        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59,130,246,0.3);
        }
        
        .tour-btn {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            border: none;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 999;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .tour-btn:hover {
            transform: scale(1.1);
        }
        
        .welcome-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        
        .welcome-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        
        .welcome-card {
            background: white;
            border-radius: 24px;
            padding: 40px;
            max-width: 500px;
            text-align: center;
            transform: scale(0.9);
            transition: transform 0.3s ease;
        }
        
        .welcome-overlay.active .welcome-card {
            transform: scale(1);
        }
        
        .welcome-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        
        .welcome-icon i {
            font-size: 40px;
            color: white;
        }
        
        .year-selector {
            background: white;
            border-radius: 15px;
            padding: 8px 15px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .year-selector:hover {
            background: #f1f5f9;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-in {
            animation: fadeInUp 0.5s ease;
        }
        
        /* ============================================
           RESPONSIVE DESIGN
           ============================================ */
        
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 15px;
            left: 15px;
            z-index: 1001;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border: none;
            color: white;
            width: 45px;
            height: 45px;
            border-radius: 12px;
            font-size: 1.5rem;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999;
        }
        
        @media (max-width: 992px) {
            .mobile-menu-toggle {
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .sidebar {
                transform: translateX(-100%);
                width: 280px;
                z-index: 1000;
                transition: transform 0.3s ease;
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
            
            .sidebar-overlay.active {
                display: block;
            }
            
            .main-content {
                margin-left: 0;
                padding: 70px 15px 30px 15px;
            }
        }
        
        @media (min-width: 768px) and (max-width: 992px) {
            .main-content {
                padding: 70px 20px 30px 20px;
            }
        }
        
        @media (max-width: 768px) {
            .stat-card {
                padding: 12px;
            }
            
            .table-container {
                border-radius: 12px;
            }
            
            .table-header {
                padding: 15px;
            }
            
            .custom-table {
                min-width: 800px;
            }
            
            .custom-table td, 
            .custom-table th {
                padding: 8px 12px;
                font-size: 0.8rem;
            }
            
            .main-content h1 {
                font-size: 1.5rem;
            }
            
            .main-content p {
                font-size: 0.85rem;
            }
            
            .year-selector {
                padding: 5px 10px;
                font-size: 0.85rem;
            }
            
            .btn-modern {
                padding: 6px 15px;
                font-size: 0.85rem;
            }
            
            .modal-dialog {
                margin: 10px;
            }
            
            .modal-body {
                padding: 15px;
            }
            
            .tour-btn {
                bottom: 15px;
                right: 15px;
                width: 45px;
                height: 45px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content h1 {
                font-size: 1.2rem;
            }
            
            .btn-modern {
                padding: 5px 12px;
                font-size: 0.75rem;
            }
            
            .year-selector {
                font-size: 0.75rem;
                padding: 4px 8px;
            }
        }
        
        @media print {
            .sidebar,
            .tour-btn,
            .btn-modern,
            .year-actions,
            .add-year-btn,
            .table-header .btn,
            .table td:last-child,
            .mobile-menu-toggle {
                display: none !important;
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .stat-card {
                break-inside: avoid;
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
        /* Improved touch targets for mobile */
.year-actions a,
.year-actions .active-indicator {
    min-height: 36px;
    min-width: 80px;
    cursor: pointer;
}

@media (max-width: 768px) {
    .year-actions a,
    .year-actions .active-indicator {
        min-height: 44px; /* Better touch target for fingers */
        font-size: 0.8rem;
    }
    
    .year-item {
        padding: 15px !important;
    }
    
    .year-name {
        margin-bottom: 10px;
        font-size: 1rem !important;
    }
}

/* Grade badge styles */
.grade-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 600;
    text-align: center;
}

.grade-badge-elementary {
    background: #3b82f6;
    color: white;
}

.grade-badge-middle {
    background: #f59e0b;
    color: white;
}

.grade-badge-high {
    background: #ef4444;
    color: white;
}

.grade-badge-multi {
    background: #10b981;
    color: white;
}

.grade-badge-default {
    background: #64748b;
    color: white;
}
    </style>
</head>
<body>

<!-- Mobile Menu Toggle Button -->
<button class="mobile-menu-toggle" id="mobileMenuToggle">
    <i class="bi bi-list"></i>
</button>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- Sidebar -->
<div class="sidebar" id="sidebar-tour">
    <div class="sidebar-header">
        <h3><i class="bi bi-book-half"></i> BJU Books</h3>
        <p>Inventory Management System</p>
    </div>
    
    <!-- Categories Navigation -->
    <div class="nav-menu">
        <div class="nav-section-title">CATEGORIES</div>
        <?php foreach($categories as $cat): ?>
        <div class="nav-item">
            <a href="?category=<?php echo $cat; ?>" class="nav-link-custom <?php echo $category_filter == $cat ? 'active' : ''; ?>">
                <i class="bi <?php echo $icons[$cat]; ?>"></i>
                <span><?php echo $cat; ?></span>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    
<!-- Year Management Section - Enhanced Version -->
<div class="nav-menu" style="border-top: 1px solid rgba(255,255,255,0.1); margin-top: 20px;">
    <div class="nav-section-title">ACADEMIC YEARS</div>
    
    <?php foreach($all_years as $year): ?>
    <div class="year-item <?php echo $year['is_active'] ? 'active' : ''; ?>" 
         style="margin-bottom: 12px; padding: 12px 15px;">
        
        <div class="year-name" style="font-size: 0.9rem; font-weight: 600;">
            <?php echo $year['year_name']; ?>
            <?php if($year['is_active']): ?>
                <span class="badge bg-success ms-2" style="font-size: 0.65rem; padding: 3px 8px;">✓ Active</span>
            <?php endif; ?>
        </div>
        
        <div class="year-actions" style="display: flex; gap: 8px; margin-top: 8px;">
            <?php if(!$year['is_active']): ?>
            <!-- Activate Button -->
            <a href="?change_year=<?php echo $year['id']; ?>" 
               style="flex: 1; background: rgba(34,197,94,0.2); color: #22c55e; padding: 6px 10px; border-radius: 8px; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 500; transition: all 0.2s;"
               onmouseover="this.style.background='rgba(34,197,94,0.3)'; this.style.transform='translateY(-1px)'"
               onmouseout="this.style.background='rgba(34,197,94,0.2)'; this.style.transform='translateY(0)'"
               onclick="return confirm('📅 Activate <?php echo $year['year_name']; ?>?\n\nThis will set this as the active academic year for the entire system.')">
                <i class="bi bi-check-circle-fill"></i>
                Activate
            </a>
            
            <!-- Delete Button -->
            <a href="?delete_year=<?php echo $year['id']; ?>" 
               style="flex: 1; background: rgba(239,68,68,0.2); color: #ef4444; padding: 6px 10px; border-radius: 8px; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 500; transition: all 0.2s;"
               onmouseover="this.style.background='rgba(239,68,68,0.3)'; this.style.transform='translateY(-1px)'"
               onmouseout="this.style.background='rgba(239,68,68,0.2)'; this.style.transform='translateY(0)'"
               onclick="return confirm('⚠️ DANGER: Delete <?php echo $year['year_name']; ?>?\n\nThis will permanently remove:\n• All books for this year\n• All inventory data\n• All student counts\n\nThis action CANNOT be undone!\n\nOnly continue if you are ABSOLUTELY sure.')">
                <i class="bi bi-trash3-fill"></i>
                Delete
            </a>
            <?php else: ?>
            <!-- Active Year Indicator -->
            <div style="flex: 1; background: rgba(34,197,94,0.15); color: #22c55e; padding: 6px 10px; border-radius: 8px; display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 500;">
                <i class="bi bi-check-lg"></i>
                Currently Active
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    
    <button class="add-year-btn" data-bs-toggle="modal" data-bs-target="#addYearModal" 
            style="margin-top: 15px; padding: 12px; font-weight: 600;">
        <i class="bi bi-plus-circle" style="font-size: 1rem;"></i> + Add New Academic Year
    </button>
</div>
</div>

<!-- Main Content -->
<div class="main-content">
<!-- Top Bar -->
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 style="font-weight: 700; color: #1e293b;"><?php echo $category_filter; ?> Department</h1>
        <p class="text-muted">Manage and track your book inventory for <?php echo $active_year['year_name']; ?></p>
    </div>
    
    <div class="d-flex gap-2">
<!-- Report Button -->
<div class="dropdown">
    <button class="btn btn-modern" style="background: #10b981; color: white; border: none;" data-bs-toggle="dropdown">
        <i class="bi bi-download"></i> <span class="d-none d-md-inline">Export</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header">📄 PDF Reports</h6></li>
        <li>
            <a class="dropdown-item" href="#" onclick="generateReport('full')">
                <i class="bi bi-file-pdf-fill text-danger"></i> Full Inventory Report (PDF)
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="#" onclick="generateReport('orders')">
                <i class="bi bi-cart-plus-fill text-primary"></i> Order Summary (PDF)
            </a>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li><h6 class="dropdown-header">📊 Excel Export</h6></li>
        <li>
            <a class="dropdown-item" href="#" onclick="exportToExcel('full')">
                <i class="bi bi-file-excel-fill text-success"></i> Full Inventory (Excel)
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="#" onclick="exportToExcel('orders')">
                <i class="bi bi-cart-plus-fill text-primary"></i> Order Summary (Excel)
            </a>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <a class="dropdown-item" href="#" onclick="window.print()">
                <i class="bi bi-printer-fill text-secondary"></i> Print Current View
            </a>
        </li>
    </ul>
</div>
        
        <div class="dropdown">
            <div class="year-selector d-flex align-items-center">
                <i class="bi bi-calendar3 me-2" style="color: #3b82f6;"></i>
                <span class="fw-semibold"><?php echo $active_year['year_name']; ?></span>
                <i class="bi bi-chevron-down ms-2"></i>
            </div>
            <ul class="dropdown-menu">
                <?php foreach($all_years as $year): ?>
                <li>
                    <a class="dropdown-item <?php echo $year['is_active'] ? 'active' : ''; ?>" href="?change_year=<?php echo $year['id']; ?>">
                        <?php echo $year['year_name']; ?>
                        <?php if($year['is_active']): ?>
                        <i class="bi bi-check-circle-fill text-success float-end"></i>
                        <?php endif; ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
    
    <!-- Statistics Cards - Responsive Grid -->
    <div class="row g-3 mb-4" id="stats-tour">
        <?php foreach($categories as $cat): 
            $stat = $category_stats[$cat];
            $damagedLost = $stat['damaged_lost'];
            $isActive = ($category_filter == $cat);
        ?>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card" style="background: <?php echo $isActive ? $colors[$cat]['light'] : 'white'; ?>; border-left: 4px solid <?php echo $colors[$cat]['bg']; ?>;" onclick="window.location.href='?category=<?php echo $cat; ?>'">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div style="width: 35px; height: 35px; background: <?php echo $colors[$cat]['bg']; ?>; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                        <i class="bi <?php echo $icons[$cat]; ?>" style="color: white; font-size: 1rem;"></i>
                    </div>
                    <?php if($isActive): ?>
                    <span class="badge" style="background: <?php echo $colors[$cat]['bg']; ?>; font-size: 0.6rem;">Viewing</span>
                    <?php endif; ?>
                </div>
                
                <div class="text-center mb-2">
                    <div style="font-size: 1.8rem; font-weight: 700; color: <?php echo $colors[$cat]['bg']; ?>;">
                        <?php echo $stat['need_to_order']; ?>
                    </div>
                    <div style="font-size: 0.65rem; color: #64748b;">books to order</div>
                </div>
                
                <div class="row text-center" style="font-size: 0.65rem;">
                    <div class="col-6">
                        <div class="fw-bold"><?php echo $stat['total_books']; ?></div>
                        <div class="text-muted">Titles</div>
                    </div>
                    <div class="col-6">
                        <div class="fw-bold"><?php echo $stat['total_students']; ?></div>
                        <div class="text-muted">Students</div>
                    </div>
                </div>
                
                <div class="mt-2 text-center">
                    <?php if($stat['total_books'] > 0): ?>
                        <?php if($stat['need_to_order'] > 0): ?>
                            <span class="badge bg-danger" style="font-size: 0.6rem;">Order Required</span>
                        <?php elseif($stat['surplus'] > 0): ?>
                            <span class="badge bg-success" style="font-size: 0.6rem;">Surplus: <?php echo $stat['surplus']; ?></span>
                        <?php else: ?>
                            <span class="badge bg-secondary" style="font-size: 0.6rem;">Stock OK</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge bg-light text-muted" style="font-size: 0.6rem;">No books</span>
                    <?php endif; ?>
                </div>
                <?php if($damagedLost > 0): ?>
                <div class="mt-1 text-center">
                    <small class="text-danger">⚠️ <?php echo $damagedLost; ?> damaged/lost</small>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Search and Filters - Responsive -->
    <div class="table-container animate-in">
        <div class="table-header">
            <div class="row g-2">
                <div class="col-12 col-md-6">
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-end-0">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" id="searchInput" class="form-control border-start-0" 
                               placeholder="Search books..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="col-6 col-md-3">
<select id="gradeFilter" class="form-select">
    <option value="">All Grades</option>
    <optgroup label="Elementary Grades">
        <option value="1" <?php echo $grade_filter == '1' ? 'selected' : ''; ?>>Grade 1</option>
        <option value="2" <?php echo $grade_filter == '2' ? 'selected' : ''; ?>>Grade 2</option>
        <option value="3" <?php echo $grade_filter == '3' ? 'selected' : ''; ?>>Grade 3</option>
        <option value="4" <?php echo $grade_filter == '4' ? 'selected' : ''; ?>>Grade 4</option>
        <option value="5" <?php echo $grade_filter == '5' ? 'selected' : ''; ?>>Grade 5</option>
        <option value="6" <?php echo $grade_filter == '6' ? 'selected' : ''; ?>>Grade 6</option>
    </optgroup>
    <optgroup label="Middle School Grades">
        <option value="7" <?php echo $grade_filter == '7' ? 'selected' : ''; ?>>Grade 7</option>
        <option value="8" <?php echo $grade_filter == '8' ? 'selected' : ''; ?>>Grade 8</option>
        <option value="9" <?php echo $grade_filter == '9' ? 'selected' : ''; ?>>Grade 9</option>
        <option value="10" <?php echo $grade_filter == '10' ? 'selected' : ''; ?>>Grade 10</option>
    </optgroup>
    <optgroup label="Multi-Grade Levels">
        <option value="Highschool" <?php echo $grade_filter == 'Highschool' ? 'selected' : ''; ?>>High School (9-12)</option>
        <option value="1-2" <?php echo $grade_filter == '1-2' ? 'selected' : ''; ?>>Grades 1-2</option>
        <option value="3-4" <?php echo $grade_filter == '3-4' ? 'selected' : ''; ?>>Grades 3-4</option>
        <option value="5-6" <?php echo $grade_filter == '5-6' ? 'selected' : ''; ?>>Grades 5-6</option>
        <option value="7-8" <?php echo $grade_filter == '7-8' ? 'selected' : ''; ?>>Grades 7-8</option>
        <option value="8-9" <?php echo $grade_filter == '8-9' ? 'selected' : ''; ?>>Grades 8-9</option>
        <option value="9-10" <?php echo $grade_filter == '9-10' ? 'selected' : ''; ?>>Grades 9-10</option>
        <option value="10-12" <?php echo $grade_filter == '10-12' ? 'selected' : ''; ?>>Grades 10-12</option>
        <option value="11-12" <?php echo $grade_filter == '11-12' ? 'selected' : ''; ?>>Grades 11-12</option>
    </optgroup>
</select>
                </div>
                <div class="col-6 col-md-3">
                    <button class="btn btn-modern btn-primary-custom w-100" data-bs-toggle="modal" data-bs-target="#addBookModal">
                        <i class="bi bi-plus-lg"></i> <span class="d-none d-md-inline">Add Book</span>
                        <span class="d-inline d-md-none"><i class="bi bi-plus-lg"></i></span>
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Books Table - Horizontal Scroll on Mobile -->
        <div class="table-responsive">
            <table class="table custom-table">
                <thead>
                    <tr>
                        <th>Book Name</th>
                        <th>Edition</th>
                        <th>Grade</th>
                        <th>Start</th>
                        <th>Good</th>
                        <th>Damaged</th>
                        <th>Lost</th>
                        <th>Storage</th>
                        <th>Total Have</th>
                        <th>Students</th>
                        <th>Order</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($books as $book): ?>
                    <tr data-id="<?php echo $book['id']; ?>">
                        <td class="editable-cell" data-field="book_name">
                            <strong><?php echo htmlspecialchars($book['book_name']); ?></strong>
                        </td>
                        <td class="editable-cell" data-field="edition"><?php echo htmlspecialchars($book['edition']); ?></td>
<td class="editable-cell" data-field="grade">
    <?php 
    $grade_value = $book['grade'];
    
    // Check if it's a numeric grade
    if(is_numeric($grade_value)) {
        echo '<span class="grade-badge grade-badge-elementary">Grade ' . $grade_value . '</span>';
    } 
    // Check for text values
    else {
        switch($grade_value) {
            case 'Highschool':
                echo '<span class="grade-badge grade-badge-high">High School (9-12)</span>';
                break;
            case '1-2':
                echo '<span class="grade-badge grade-badge-multi">Grades 1-2</span>';
                break;
            case '3-4':
                echo '<span class="grade-badge grade-badge-multi">Grades 3-4</span>';
                break;
            case '5-6':
                echo '<span class="grade-badge grade-badge-multi">Grades 5-6</span>';
                break;
            case '7-8':
                echo '<span class="grade-badge grade-badge-middle">Grades 7-8</span>';
                break;
            case '8-9':
                echo '<span class="grade-badge grade-badge-middle">Grades 8-9</span>';
                break;
            case '9-10':
                echo '<span class="grade-badge grade-badge-high">Grades 9-10</span>';
                break;
            case '10-12':
                echo '<span class="grade-badge grade-badge-high">Grades 10-12</span>';
                break;
            case '11-12':
                echo '<span class="grade-badge grade-badge-high">Grades 11-12</span>';
                break;
            default:
                echo '<span class="grade-badge grade-badge-default">' . htmlspecialchars($grade_value) . '</span>';
        }
    }
    ?>
</td>
                        <td class="editable-cell" data-field="start_quantity"><?php echo $book['start_quantity']; ?></td>
                        <td class="editable-cell" data-field="good_condition"><?php echo $book['good_condition']; ?></td>
                        <td class="editable-cell" data-field="damaged"><?php echo $book['damaged']; ?></td>
                        <td class="editable-cell" data-field="lost"><?php echo $book['lost']; ?></td>
                        <td class="editable-cell" data-field="in_storage"><?php echo $book['in_storage']; ?></td>
                        <td class="editable-cell" data-field="total_books_have"><?php echo $book['total_books_have']; ?></td>
                        <td class="editable-cell" data-field="students_needed"><?php echo $book['students_needed']; ?></td>
                        <td>
                            <?php 
                            $order_total = $book['order_total'];
                            if($order_total > 0): ?>
                                <span class="badge-order positive">+<?php echo $order_total; ?></span>
                            <?php elseif($order_total < 0): ?>
                                <span class="badge-order negative"><?php echo $order_total; ?></span>
                            <?php else: ?>
                                <span class="badge-order zero">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-link text-danger" onclick="deleteBook(<?php echo $book['id']; ?>)">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Tour Button -->
<button class="tour-btn" id="start-tour-btn" title="Take a tour">
    <i class="bi bi-question-lg"></i>
</button>

<!-- Welcome Modal -->
<div class="welcome-overlay" id="welcomeOverlay">
    <div class="welcome-card">
        <div class="welcome-icon">
            <i class="bi bi-star-fill"></i>
        </div>
        <h2 class="mb-3">Welcome to BJU Books!</h2>
        <p class="text-muted mb-4">We're excited to help you manage your book inventory. Let us show you around!</p>
        <div class="d-flex gap-3 justify-content-center">
            <button class="btn btn-light" id="skipTourBtn">Skip Tour</button>
            <button class="btn btn-primary-custom" id="startWelcomeTour">Start Tour</button>
        </div>
    </div>
</div>

<!-- Add Year Modal -->
<div class="modal fade" id="addYearModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-calendar-plus"></i> Add New Academic Year</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_year">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Year Name</label>
                        <input type="text" name="year_name" class="form-control" placeholder="e.g., SY 2027-2028" required>
                        <small class="text-muted">Format: SY YYYY-YYYY (e.g., SY 2027-2028)</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Start Date</label>
                        <input type="date" name="start_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">End Date</label>
                        <input type="date" name="end_date" class="form-control" required>
                    </div>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> New years start as inactive. You can activate them after adding your books.
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary-custom">Create Year</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Book Modal -->
<div class="modal fade" id="addBookModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle"></i> Add New Book</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addBookForm">
                    <div class="row g-3">
                        <!-- Category -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Category *</label>
                            <select name="category" class="form-select" required>
                                <option value="Reading">📖 Reading</option>
                                <option value="Spelling">✏️ Spelling</option>
                                <option value="Grammar">📝 Grammar</option>
                                <option value="Science">🔬 Science</option>
                                <option value="Civics">🏛️ Civics</option>
                            </select>
                        </div>
                        
                        <!-- Book Name Dropdown with Common BJU Books -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Book Name *</label>
                            <select name="book_name" id="bookNameSelect" class="form-select" required>
                                <option value="">-- Select a book or type custom --</option>
                                <optgroup label="Reading Books">
                                    <option value="Reading 1 C Student Text">Reading 1 C Student Text</option>
                                    <option value="Reading 1D Student Text">Reading 1D Student Text</option>
                                    <option value="Reading 1E Student Text">Reading 1E Student Text</option>
                                    <option value="Reading 1F Student Text">Reading 1F Student Text</option>
                                    <option value="Reading 1 Student Worktext">Reading 1 Student Worktext</option>
                                    <option value="Reading 2A Student Text">Reading 2A Student Text</option>
                                    <option value="Reading 2B Student Text">Reading 2B Student Text</option>
                                    <option value="Reading 2C Student Text">Reading 2C Student Text</option>
                                    <option value="Reading 2D Student Text">Reading 2D Student Text</option>
                                    <option value="Reading 2 Student Worktext">Reading 2 Student Worktext</option>
                                    <option value="Reading 3A Student Text">Reading 3A Student Text</option>
                                    <option value="Reading 3B Student Text">Reading 3B Student Text</option>
                                    <option value="Reading 3 Student Worktext">Reading 3 Student Worktext</option>
                                    <option value="Reading 4 Student Text">Reading 4 Student Text</option>
                                    <option value="Reading 4 Student Worktext">Reading 4 Student Worktext</option>
                                    <option value="Reading 5 Student Text">Reading 5 Student Text</option>
                                    <option value="Reading 5 Student Worktext">Reading 5 Student Worktext</option>
                                    <option value="Perspective in Literature Student Text">Perspective in Literature Student Text</option>
                                    <option value="Perspective in Literature Student WorkText">Perspective in Literature Student WorkText</option>
                                    <option value="British Literature Student Text">British Literature Student Text</option>
                                    <option value="Making Connections in Literature Student Text">Making Connections in Literature Student Text</option>
                                </optgroup>
                                <optgroup label="Spelling Books">
                                    <option value="Spelling 1 Student Worktext">Spelling 1 Student Worktext</option>
                                    <option value="Spelling 2 Student Worktext">Spelling 2 Student Worktext</option>
                                    <option value="Spelling 3 Student Worktext">Spelling 3 Student Worktext</option>
                                    <option value="Spelling 4 Student Worktext">Spelling 4 Student Worktext</option>
                                    <option value="Spelling 5 Student Worktext">Spelling 5 Student Worktext</option>
                                    <option value="Spelling 6 Student Worktext">Spelling 6 Student Worktext</option>
                                </optgroup>
                                <optgroup label="Grammar Books">
                                    <option value="English 2 Student Worktext">English 2 Student Worktext</option>
                                    <option value="English 3 Student Worktext">English 3 Student Worktext</option>
                                    <option value="English 4 Student Worktext">English 4 Student Worktext</option>
                                    <option value="English 5 Student Worktext">English 5 Student Worktext</option>
                                    <option value="English 6 Student Worktext">English 6 Student Worktext</option>
                                    <option value="Writing & Grammar 7 Worktext">Writing &amp; Grammar 7 Worktext</option>
                                    <option value="Writing & Grammar 8 Worktext">Writing &amp; Grammar 8 Worktext</option>
                                    <option value="Writing & Grammar 9 Worktext">Writing &amp; Grammar 9 Worktext</option>
                                    <option value="Writing & Grammar 10 Worktext">Writing &amp; Grammar 10 Worktext</option>
                                    <option value="Writing & Grammar 11 Worktext">Writing &amp; Grammar 11 Worktext</option>
                                    <option value="Writing & Grammar 12 Worktext">Writing &amp; Grammar 12 Worktext</option>
                                </optgroup>
                                <optgroup label="Science Books">
                                    <option value="Science 1 Student Text">Science 1 Student Text</option>
                                    <option value="Science 1 Student Activities">Science 1 Student Activities</option>
                                    <option value="Science 2 Student Text">Science 2 Student Text</option>
                                    <option value="Science 2 Activities">Science 2 Activities</option>
                                    <option value="Science 3 Student Text">Science 3 Student Text</option>
                                    <option value="Science 3 Activities">Science 3 Activities</option>
                                    <option value="Science 4 Student Text">Science 4 Student Text</option>
                                    <option value="Science 4 Activities">Science 4 Activities</option>
                                    <option value="Science 5 Student Text">Science 5 Student Text</option>
                                    <option value="Science 5 Activities">Science 5 Activities</option>
                                    <option value="Science 6 Student Text">Science 6 Student Text</option>
                                    <option value="Science 6 Activities">Science 6 Activities</option>
                                    <option value="Earth Science Student Text">Earth Science Student Text</option>
                                    <option value="Earth Science Lab Manual">Earth Science Lab Manual</option>
                                    <option value="Life Science Student Text">Life Science Student Text</option>
                                    <option value="Life Science Student Activities">Life Science Student Activities</option>
                                    <option value="Physical Science Student Text">Physical Science Student Text</option>
                                    <option value="Physical Science Student Lab Manual">Physical Science Student Lab Manual</option>
                                    <option value="Chemistry Student Text">Chemistry Student Text</option>
                                    <option value="Chemistry Lab Manual">Chemistry Lab Manual</option>
                                    <option value="Physics Student Text">Physics Student Text</option>
                                    <option value="Physics Lab Manual">Physics Lab Manual</option>
                                    <option value="Biology Student Text">Biology Student Text</option>
                                </optgroup>
                                <optgroup label="Civics/History Books">
                                    <option value="World History Student Text">World History Student Text</option>
                                    <option value="World History Student Activities">World History Student Activities</option>
                                    <option value="American Republic Student Text">American Republic Student Text</option>
                                    <option value="Heritage Studies 4 Student Text">Heritage Studies 4 Student Text</option>
                                    <option value="Heritage Studies 5 Student Text">Heritage Studies 5 Student Text</option>
                                    <option value="Heritage Studies 6 Student Text">Heritage Studies 6 Student Text</option>
                                </optgroup>
                            </select>
                            <small class="text-muted">Or type custom name below</small>
                        </div>
                        
                        <!-- Custom Book Name (appears when needed) -->
                        <div class="col-md-12" id="customBookDiv" style="display: none;">
                            <label class="form-label fw-semibold">Custom Book Name</label>
                            <input type="text" id="customBookName" name="custom_book_name" class="form-control" placeholder="Enter custom book name">
                            <small class="text-muted">Leave blank if you selected from dropdown</small>
                        </div>

                        <!-- Edition -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Edition</label>
                            <select name="edition" class="form-select">
                                <option value="">-- Select Edition --</option>
                                <option value="1st Edition">1st Edition</option>
                                <option value="2nd Edition">2nd Edition</option>
                                <option value="3rd Edition">3rd Edition</option>
                                <option value="4th Edition">4th Edition</option>
                                <option value="5th Edition">5th Edition</option>
                                <option value="6th Edition">6th Edition</option>
                            </select>
                        </div>
                        
                        <!-- Grade Level -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Grade Level *</label>
                            <select name="grade" id="gradeSelect" class="form-select" required>
                                <option value="">-- Select Grade --</option>
                                <optgroup label="Elementary Grades">
                                    <option value="1">Grade 1</option>
                                    <option value="2">Grade 2</option>
                                    <option value="3">Grade 3</option>
                                    <option value="4">Grade 4</option>
                                    <option value="5">Grade 5</option>
                                    <option value="6">Grade 6</option>
                                </optgroup>
                                <optgroup label="Middle School Grades">
                                    <option value="7">Grade 7</option>
                                    <option value="8">Grade 8</option>
                                    <option value="9">Grade 9</option>
                                    <option value="10">Grade 10</option>
                                </optgroup>
                                <optgroup label="High School (Multi-Grade)">
                                    <option value="Highschool">High School (9-12)</option>
                                    <option value="9-10">Grades 9-10</option>
                                    <option value="10-12">Grades 10-12</option>
                                    <option value="11-12">Grades 11-12</option>
                                </optgroup>
                                <optgroup label="Multi-Grade Levels">
                                    <option value="1-2">Grades 1-2</option>
                                    <option value="3-4">Grades 3-4</option>
                                    <option value="5-6">Grades 5-6</option>
                                    <option value="7-8">Grades 7-8</option>
                                    <option value="8-9">Grades 8-9</option>
                                    <option value="9-10">Grades 9-10</option>
                                </optgroup>
                            </select>
                        </div>
                        
                        <!-- ISBN -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">ISBN (Optional)</label>
                            <input type="text" name="isbn" class="form-control" placeholder="978-0-00000-000-0">
                        </div>
                        
                        <!-- Quantity Fields -->
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Start Quantity</label>
                            <input type="number" name="start_quantity" class="form-control" value="0">
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Good Condition</label>
                            <input type="number" name="good_condition" class="form-control" value="0">
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Damaged</label>
                            <input type="number" name="damaged" class="form-control" value="0">
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Lost</label>
                            <input type="number" name="lost" class="form-control" value="0">
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">In Storage</label>
                            <input type="number" name="in_storage" class="form-control" value="0">
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Students Needed</label>
                            <input type="number" name="students_needed" class="form-control" value="0">
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Copyright Year</label>
                            <input type="text" name="copyright_year" class="form-control" placeholder="e.g., 2024">
                        </div>
                        
                        <!-- Condition Notes -->
                        <div class="col-md-12">
                            <label class="form-label fw-semibold">Condition Notes</label>
                            <textarea name="condition_notes" class="form-control" rows="2" placeholder="Any notes about book condition..."></textarea>
                        </div>
                    </div>
                    <input type="hidden" name="academic_year_id" value="<?php echo $active_year['id']; ?>">
                    <input type="hidden" name="book_type" id="bookType" value="textbook">
                </form>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary-custom" onclick="saveBook()">Save Book</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/shepherd.js@10.0.1/dist/js/shepherd.min.js"></script>
<script>
    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true
    });
    
    // Guided Tour
    let tour;
    
    function initializeTour() {
        tour = new Shepherd.Tour({
            defaultStepOptions: {
                cancelIcon: { enabled: true },
                classes: 'shadow-lg',
                scrollTo: { behavior: 'smooth', block: 'center' }
            },
            useModalOverlay: true
        });
        
        tour.addStep({
            id: 'welcome',
            title: '👋 Welcome to BJU Books System!',
            text: 'This system helps you manage your book inventory, track damaged books, and calculate orders automatically.',
            attachTo: { element: '.main-content h1', on: 'bottom' },
            buttons: [{ text: 'Next', action: tour.next, classes: 'shepherd-button-primary' }]
        });
        
        tour.addStep({
            id: 'sidebar',
            title: '📚 Navigation & Year Management',
            text: 'Use the sidebar to switch between categories AND manage academic years. You can add new years, activate them, or delete old ones.',
            attachTo: { element: '#sidebar-tour', on: 'right' },
            buttons: [{ text: 'Back', action: tour.back }, { text: 'Next', action: tour.next, classes: 'shepherd-button-primary' }]
        });
        
        tour.addStep({
            id: 'stats',
            title: '📊 Quick Statistics',
            text: 'These cards show you at a glance how many books you need to order for each category. Click any card to go to that category!',
            attachTo: { element: '#stats-tour', on: 'bottom' },
            buttons: [{ text: 'Back', action: tour.back }, { text: 'Next', action: tour.next, classes: 'shepherd-button-primary' }]
        });
        
        tour.addStep({
            id: 'table',
            title: '✏️ Editable Inventory Table',
            text: 'Double-click any cell to edit values! The system automatically recalculates totals and order quantities.',
            attachTo: { element: '.table-container', on: 'top' },
            buttons: [{ text: 'Back', action: tour.back }, { text: 'Finish', action: () => { tour.complete(); setTourCompleted(); }, classes: 'shepherd-button-primary' }]
        });
    }
    
    function setTourCompleted() {
        document.cookie = "tour_completed=yes; path=/; max-age=" + (365 * 24 * 60 * 60);
    }
    
    function startTour() {
        if (tour) { tour.start(); }
        else { initializeTour(); tour.start(); }
    }
    
    <?php if($show_tour): ?>
    $(document).ready(function() {
        initializeTour();
        setTimeout(() => $('#welcomeOverlay').addClass('active'), 500);
    });
    <?php endif; ?>
    
    $('#startWelcomeTour').click(function() {
        $('#welcomeOverlay').removeClass('active');
        setTimeout(() => startTour(), 300);
    });
    
    $('#skipTourBtn').click(function() {
        $('#welcomeOverlay').removeClass('active');
        setTourCompleted();
    });
    
    $('#start-tour-btn').click(function() { startTour(); });
    
    // Calculate order total
    function calculateOrderTotal(row) {
        let start = parseInt($(row).find('[data-field="start_quantity"]').text()) || 0;
        let damaged = parseInt($(row).find('[data-field="damaged"]').text()) || 0;
        let lost = parseInt($(row).find('[data-field="lost"]').text()) || 0;
        let inStorage = parseInt($(row).find('[data-field="in_storage"]').text()) || 0;
        let students = parseInt($(row).find('[data-field="students_needed"]').text()) || 0;
        
        let totalLostDamaged = damaged + lost;
        let totalHave = start + inStorage - totalLostDamaged;
        let orderTotal = students - totalHave;
        
        $(row).find('[data-field="total_books_have"]').text(totalHave);
        
        let orderCell = $(row).find('td:eq(10)');
        if(orderTotal > 0) orderCell.html(`<span class="badge-order positive">+${orderTotal}</span>`);
        else if(orderTotal < 0) orderCell.html(`<span class="badge-order negative">${orderTotal}</span>`);
        else orderCell.html(`<span class="badge-order zero">0</span>`);
        
        $.ajax({
            url: 'ajax/update_calculations.php',
            method: 'POST',
            data: { id: $(row).data('id'), total_lost_damaged: totalLostDamaged, total_books_have: totalHave, order_total: orderTotal }
        });
    }
    
    // Inline editing
    $(document).on('dblclick', '.editable-cell', function() {
        let currentValue = $(this).text();
        let field = $(this).data('field');
        let row = $(this).closest('tr');
        let bookId = row.data('id');
        
        let input = $(`<input type="${field.includes('name') || field.includes('edition') ? 'text' : 'number'}" class="form-control form-control-sm" value="${currentValue.trim()}">`);
        $(this).html(input);
        input.focus();
        
        input.blur(function() {
            let newValue = input.val();
            $.ajax({
                url: 'ajax/update_book.php',
                method: 'POST',
                data: { id: bookId, field: field, value: newValue },
                success: function(response) {
                    if(response.success) {
                        $(this).parent().text(newValue);
                        calculateOrderTotal(row);
                        Toast.fire({ icon: 'success', title: 'Updated successfully' });
                    }
                }.bind(this)
            });
        });
    });
    
    function saveBook() {
        let formData = $('#addBookForm').serialize();
        $.ajax({
            url: 'ajax/add_book.php',
            method: 'POST',
            data: formData,
            success: function(response) {
                if(response.success) {
                    Toast.fire({ icon: 'success', title: 'Book added successfully' });
                    setTimeout(() => location.reload(), 1500);
                } else {
                    Swal.fire('Error', response.error, 'error');
                }
            }
        });
    }
    
    function deleteBook(id) {
        Swal.fire({
            title: 'Are you sure?',
            text: "This action cannot be undone!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: 'ajax/delete_book.php',
                    method: 'POST',
                    data: { id: id },
                    success: function(response) {
                        if(response.success) {
                            Toast.fire({ icon: 'success', title: 'Book deleted successfully' });
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            Swal.fire('Error', response.error, 'error');
                        }
                    }
                });
            }
        });
    }
    
    $('#searchInput, #gradeFilter').on('change keyup', function() {
        let search = $('#searchInput').val();
        let grade = $('#gradeFilter').val();
        let category = '<?php echo $category_filter; ?>';
        window.location.href = `?category=${category}&search=${search}&grade=${grade}`;
    });
    
    $(document).ready(function() {
        $('table tbody tr').each(function() { calculateOrderTotal($(this)); });
    });
    
    // Mobile Menu Toggle
    let mobileMenuToggle = document.getElementById('mobileMenuToggle');
    let sidebar = document.querySelector('.sidebar');
    let sidebarOverlay = document.getElementById('sidebarOverlay');
    
    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
            sidebarOverlay.classList.toggle('active');
            document.body.style.overflow = sidebar.classList.contains('open') ? 'hidden' : '';
        });
    }
    
    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', function() {
            sidebar.classList.remove('open');
            sidebarOverlay.classList.remove('active');
            document.body.style.overflow = '';
        });
    }
    
    // Close sidebar when clicking a link on mobile
    document.querySelectorAll('.nav-link-custom, .year-item a').forEach(link => {
        link.addEventListener('click', function() {
            if (window.innerWidth <= 992) {
                sidebar.classList.remove('open');
                sidebarOverlay.classList.remove('active');
                document.body.style.overflow = '';
            }
        });
    });
    
    // Handle window resize
    window.addEventListener('resize', function() {
        if (window.innerWidth > 992) {
            sidebar.classList.remove('open');
            sidebarOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });

    // Report Generation Functions
function generateReport(type) {
    let year = '<?php echo $active_year['year_name']; ?>';
    let category = '<?php echo $category_filter; ?>';
    
    Swal.fire({
        title: 'Generating Report...',
        text: 'Please wait while we prepare your report.',
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
    
    $.ajax({
        url: 'ajax/generate_report.php',
        method: 'POST',
        data: {
            type: type,
            year: year,
            category: category,
            year_id: '<?php echo $active_year['id']; ?>'
        },
        success: function(response) {
            Swal.close();
            if(response.success) {
                if(type === 'full' || type === 'orders' || type === 'damaged') {
                    // Open PDF in new tab
                    window.open('reports/' + response.filename, '_blank');
                    Toast.fire({
                        icon: 'success',
                        title: 'Report generated successfully!'
                    });
                }
            } else {
                Swal.fire('Error', response.error, 'error');
            }
        },
        error: function() {
            Swal.close();
            Swal.fire('Error', 'Failed to generate report', 'error');
        }
    });
}

// Print Styles for better printing
function printReport() {
    window.print();
}

// Handle custom book name input
$('#bookNameSelect').change(function() {
    var selectedValue = $(this).val();
    if (selectedValue === "") {
        $('#customBookDiv').show();
        $('#customBookName').prop('required', true);
    } else {
        $('#customBookDiv').hide();
        $('#customBookName').prop('required', false);
        $('#customBookName').val('');
    }
});

// Update saveBook function to handle custom book name
function saveBook() {
    let formData = $('#addBookForm').serialize();
    
    // If custom book name is provided, use that instead
    let bookName = $('#bookNameSelect').val();
    let customBookName = $('#customBookName').val();
    
    if (bookName === "" && customBookName === "") {
        Swal.fire('Error', 'Please select or enter a book name', 'error');
        return;
    }
    
    // Replace book_name with custom if provided
    if (customBookName !== "") {
        let newFormData = formData.replace(/book_name=[^&]*/, 'book_name=' + encodeURIComponent(customBookName));
        formData = newFormData;
    }
    
    $.ajax({
        url: 'ajax/add_book.php',
        method: 'POST',
        data: formData,
        success: function(response) {
            if(response.success) {
                Toast.fire({ icon: 'success', title: 'Book added successfully' });
                setTimeout(() => location.reload(), 1500);
            } else {
                Swal.fire('Error', response.error, 'error');
            }
        },
        error: function(xhr, status, error) {
            Swal.fire('Error', 'Failed to add book: ' + error, 'error');
        }
    });
}

// Excel Export Function - Force download
function exportToExcel(type) {
    let year = '<?php echo $active_year['year_name']; ?>';
    let year_id = '<?php echo $active_year['id']; ?>';
    let category = '<?php echo $category_filter; ?>';
    
    Swal.fire({
        title: 'Generating Excel File...',
        text: 'Please wait while we prepare your Excel export.',
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
    
    // Create a form to submit POST request
    let form = document.createElement('form');
    form.method = 'POST';
    form.action = 'ajax/export_excel.php';
    form.target = '_blank';
    
    let typeInput = document.createElement('input');
    typeInput.type = 'hidden';
    typeInput.name = 'type';
    typeInput.value = type;
    form.appendChild(typeInput);
    
    let yearInput = document.createElement('input');
    yearInput.type = 'hidden';
    yearInput.name = 'year';
    yearInput.value = year;
    form.appendChild(yearInput);
    
    let yearIdInput = document.createElement('input');
    yearIdInput.type = 'hidden';
    yearIdInput.name = 'year_id';
    yearIdInput.value = year_id;
    form.appendChild(yearIdInput);
    
    let categoryInput = document.createElement('input');
    categoryInput.type = 'hidden';
    categoryInput.name = 'category';
    categoryInput.value = category;
    form.appendChild(categoryInput);
    
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
    
    Swal.close();
    Toast.fire({
        icon: 'success',
        title: 'Excel file is downloading!'
    });
}
</script>
</body>
</html>