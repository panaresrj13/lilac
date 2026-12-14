<?php
/**
 * Database configuration for LILAC Awards System
 */

require_once __DIR__ . '/security.php';

// Never print PHP errors/stack traces into API (JSON) responses; they still go to the error log.
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath(dirname($_SERVER['SCRIPT_FILENAME'])) === realpath(__DIR__)) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// CSRF defence: reject state-changing requests that come from another site.
lilac_enforce_same_origin();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'lilac');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// File upload configuration
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('MAX_AUDIO_SIZE', 50 * 1024 * 1024); // 50MB for audio files
define('UPLOAD_DIR', __DIR__ . '/../uploads/awards/');
define('ALLOWED_FILE_TYPES', [
    'image/jpeg',
    'image/png', 
    'image/jpg',
    'application/pdf',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
]);
define('ALLOWED_AUDIO_TYPES', [
    'audio/mpeg',
    'audio/mp3',
    'audio/wav',
    'audio/wave',
    'audio/x-wav',
    'audio/ogg',
    'audio/webm',
    'audio/mp4',
    'audio/aac',
    'audio/flac',
    'audio/x-m4a'
]);

// OCR Configuration
define('TESSERACT_PATH_LINUX', '/usr/bin/tesseract');
define('TESSERACT_PATH_WINDOWS', 'C:\Program Files\Tesseract-OCR\tesseract.exe');
define('ENABLE_OCR', true); // Toggle OCR functionality

// Analysis configuration
define('MIN_SCORE_THRESHOLD', 20); // Minimum score to include in results
define('ELIGIBLE_SCORE_THRESHOLD', 80); // Score threshold for "Eligible" status
define('PARTIAL_SCORE_THRESHOLD', 60); // Score threshold for "Partially Eligible" status

// File processing limits
define('MAX_PDF_SIZE', 50 * 1024 * 1024); // 50MB max for PDF processing
define('OCR_TIMEOUT', 120); // OCR timeout in seconds

/**
 * Get database connection with fallback options
 * Priority: MySQL (for XAMPP) -> SQLite -> File-based fallback
 */
function getDatabaseConnection() {
    static $pdo = null;

    if ($pdo === null) {
        // Try MySQL first (for XAMPP users)
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

            logActivity('MySQL database connection established successfully', 'INFO');
            return $pdo;

        } catch (PDOException $e) {
            logActivity('MySQL connection failed: ' . $e->getMessage() . ' - Trying SQLite fallback', 'WARNING');
        }

        // Fallback to SQLite if MySQL is not available
        if (extension_loaded('pdo_sqlite')) {
            try {
                $dbPath = __DIR__ . '/../database/lilac.db';

                // Ensure database directory exists
                $dbDir = dirname($dbPath);
                if (!is_dir($dbDir)) {
                    mkdir($dbDir, 0755, true);
                }

                $pdo = new PDO('sqlite:' . $dbPath);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                // Create tables if they don't exist
                createTables($pdo);

                logActivity('SQLite database connection established successfully', 'INFO');
                return $pdo;

            } catch (PDOException $e) {
                logActivity('SQLite connection failed: ' . $e->getMessage(), 'WARNING');
            }
        }

        // Final fallback: Use file-based storage
        logActivity('Using file-based database fallback', 'INFO');
        $pdo = new FileBasedDatabase();
    }

    return $pdo;
}

/**
 * File-based database fallback class
 */
class FileBasedDatabase {
    private $dataDir;
    
    public function __construct() {
        $this->dataDir = __DIR__ . '/../data/';
        if (!is_dir($this->dataDir)) {
            mkdir($this->dataDir, 0755, true);
        }
    }
    
    public function query($sql) {
        // For simple SELECT queries, return empty results
        if (stripos($sql, 'SELECT') === 0) {
            return new FileBasedStatement([]);
        }
        
        // For other queries, just log them
        logActivity('File-based DB query (not executed): ' . $sql, 'INFO');
        return new FileBasedStatement([]);
    }
    
    public function prepare($sql) {
        return new FileBasedStatement([]);
    }
    
    public function exec($sql) {
        logActivity('File-based DB exec (not executed): ' . $sql, 'INFO');
        return 0;
    }
}

/**
 * File-based statement fallback class
 */
class FileBasedStatement {
    private $data;
    
    public function __construct($data = []) {
        $this->data = is_array($data) ? $data : [];
    }
    
    public function execute($params = []) {
        return true;
    }
    
    public function fetchAll($mode = PDO::FETCH_ASSOC) {
        return $this->data;
    }
    
    public function fetch($mode = PDO::FETCH_ASSOC) {
        return $this->data[0] ?? false;
    }
    
    public function rowCount() {
        return count($this->data);
    }
    
    public function bindParam($parameter, &$variable, $type = null) {
        return true;
    }
    
    public function bindValue($parameter, $value, $type = null) {
        return true;
    }
}

/**
 * Create necessary database tables
 */
function createTables($pdo) {
    // Award analysis table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS award_analysis (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            description TEXT,
            file_name TEXT,
            file_path TEXT,
            detected_text TEXT,
            analysis_results TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // Awards criteria cache table (for performance)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS awards_criteria_cache (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            award_name TEXT UNIQUE NOT NULL,
            criteria_data TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
}

/**
 * Map extension to canonical MIME for award analysis (matches extractTextFromFile / validators).
 */
function getAwardFileMimeFromExtension($extension) {
    $extension = strtolower((string) $extension);
    $map = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'webm' => 'audio/webm',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'flac' => 'audio/flac',
    ];
    return $map[$extension] ?? null;
}

/**
 * Resolve MIME for an upload/reanalyze file. On Windows/XAMPP, mime_content_type often returns
 * application/octet-stream or application/zip for DOCX; fall back to extension so validation matches reality.
 */
function resolveAwardAnalysisMimeType(array $file) {
    $allowedTypes = array_merge(ALLOWED_FILE_TYPES, ALLOWED_AUDIO_TYPES);
    $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $fromExt = getAwardFileMimeFromExtension($extension);

    $detected = null;
    if (!empty($file['tmp_name']) && is_readable($file['tmp_name']) && function_exists('mime_content_type')) {
        $detected = @mime_content_type($file['tmp_name']);
    }

    // DOCX is a ZIP container — servers often report application/zip
    if ($extension === 'docx' && in_array($detected, ['application/zip', 'application/x-zip-compressed'], true)) {
        $detected = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    }

    if ($detected && in_array($detected, $allowedTypes, true)) {
        return $detected;
    }

    if ($fromExt && in_array($fromExt, $allowedTypes, true)) {
        return $fromExt;
    }

    return $detected ?: $fromExt;
}

/**
 * Validate file upload
 */
function validateFileUpload($file) {
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload failed with error code: ' . $file['error']);
    }
    
    // Check file size
    if ($file['size'] > MAX_FILE_SIZE) {
        throw new Exception('File size exceeds ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB limit');
    }
    
    // The extension decides how the file is stored/served, so it must be on the allow-list too
    // (content sniffing alone lets e.g. "shell.php" with PNG magic bytes through).
    $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (getAwardFileMimeFromExtension($extension) === null) {
        throw new Exception('Invalid file type. Allowed types: JPG, PNG, PDF, DOCX, MP3, WAV, OGG, M4A, AAC, FLAC');
    }

    $fileType = resolveAwardAnalysisMimeType($file);
    
    // Check if it's an audio file (use larger size limit)
    $isAudio = $fileType && in_array($fileType, ALLOWED_AUDIO_TYPES, true);
    $maxSize = $isAudio ? MAX_AUDIO_SIZE : MAX_FILE_SIZE;
    
    if ($file['size'] > $maxSize) {
        throw new Exception('File size exceeds ' . ($maxSize / 1024 / 1024) . 'MB limit');
    }
    
    // Check file type (allow both regular files and audio files)
    $allowedTypes = array_merge(ALLOWED_FILE_TYPES, ALLOWED_AUDIO_TYPES);
    if (!$fileType || !in_array($fileType, $allowedTypes, true)) {
        throw new Exception('Invalid file type. Allowed types: JPG, PNG, PDF, DOCX, MP3, WAV, OGG, M4A, AAC, FLAC');
    }
    
    return true;
}

/**
 * Get Tesseract OCR path based on operating system and availability
 */
function getTesseractPath() {
    static $tesseractPath = null;
    
    if ($tesseractPath !== null) {
        return $tesseractPath;
    }
    
    if (!ENABLE_OCR) {
        return null;
    }
    
    // Check common paths based on OS
    $commonPaths = [];
    if (PHP_OS_FAMILY === 'Windows') {
        $commonPaths = [
            TESSERACT_PATH_WINDOWS,
            'tesseract.exe',
            'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
            'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
            'C:\\tesseract\\tesseract.exe',
            'C:\\Users\\' . get_current_user() . '\\AppData\\Local\\Tesseract-OCR\\tesseract.exe',
            'C:\\Users\\Administrator\\Downloads\\THESIS DOCS\\tesseract.exe'
        ];
    } else {
        $commonPaths = [
            TESSERACT_PATH_LINUX,
            '/usr/local/bin/tesseract',
            '/opt/homebrew/bin/tesseract',
            'tesseract'
        ];
    }
    
    foreach ($commonPaths as $path) {
        if ($path === 'tesseract' || $path === 'tesseract.exe') {
            // Check if in PATH
            $output = shell_exec((PHP_OS_FAMILY === 'Windows' ? 'where' : 'which') . ' ' . escapeshellarg($path) . ' 2>nul 2>/dev/null');
            if (!empty($output)) {
                $tesseractPath = trim((string)$output);
                break;
            }
        } else {
            if (file_exists($path)) {
                $tesseractPath = $path;
                break;
            }
        }
    }
    
    return $tesseractPath;
}

/**
 * Check if pdftotext is available
 */
function isPdftotextAvailable() {
    static $available = null;
    
    if ($available !== null) {
        return $available;
    }
    
    $command = (PHP_OS_FAMILY === 'Windows' ? 'where' : 'which') . ' pdftotext 2>nul 2>/dev/null';
    $output = shell_exec($command);
    $available = !empty($output) && !empty(trim((string)$output));
    
    return $available;
}

/**
 * Log errors and activities
 */
function logActivity($message, $level = 'INFO') {
    $logFile = __DIR__ . '/../logs/activity.log';
    $logDir = dirname($logFile);
    
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] [$level] $message" . PHP_EOL;
    
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

/**
 * Sanitize input data
 */
function sanitizeInput($data) {
    if ($data === null) {
        return '';
    }
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate unique filename
 */
function generateUniqueFileName($originalName) {
    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    return uniqid() . '_' . time() . '.' . $extension;
}

/**
 * Generate safe randomized filename
 */
function generateSafeFileName($originalName, $extension) {
    // Create a secure random filename with timestamp and random component
    $timestamp = time();
    $random = bin2hex(random_bytes(8));
    $extension = strtolower(trim((string)$extension, '.'));
    
    // Sanitize extension to prevent path traversal
    $extension = preg_replace('/[^a-z0-9]/', '', $extension);
    if (empty($extension)) {
        $extension = 'file';
    }
    
    return $timestamp . '_' . $random . '.' . $extension;
}

// Initialize database connection
$pdo = getDatabaseConnection();
?>
