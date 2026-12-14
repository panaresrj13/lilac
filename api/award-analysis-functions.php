<?php
// Library of award analysis functions (no main execution)

require_once 'config.php';

/**
 * Clean and normalize text for matching (From Awards Page Logic)
 */
function cleanText($text) {
    // Convert to lowercase
    $text = strtolower($text);

    // Remove special characters and extra spaces
    $text = preg_replace('/[^a-z0-9\s]/', ' ', $text);
    $text = preg_replace('/\s+/', ' ', $text);

    return trim($text);
}

/**
 * Calculate weighted keyword match percentage (From Awards Page Logic)
 */
/**
 * Extract keywords from requirements/criteria text
 */
function extractKeywordsFromRequirements($requirements) {
    $keywords = [];
    
    if (empty($requirements)) {
        return $keywords;
    }
    
    // Handle different formats: JSON array, newline-separated string, or plain text
    $requirementsText = '';
    if (is_array($requirements)) {
        $requirementsText = implode("\n", $requirements);
    } else if (is_string($requirements)) {
        // Try to parse as JSON first
        $decoded = json_decode($requirements, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $requirementsText = implode("\n", $decoded);
        } else {
            $requirementsText = $requirements;
        }
    }
    
    // Split by newlines to get individual criteria
    $criteriaLines = array_filter(array_map('trim', explode("\n", $requirementsText)));
    
    // Extract meaningful words from each criterion
    $stopWords = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by', 'from', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'should', 'could', 'may', 'might', 'must', 'can', 'this', 'that', 'these', 'those', 'it', 'its', 'they', 'them', 'their', 'there', 'then', 'than'];
    
    foreach ($criteriaLines as $line) {
        // Clean and normalize the line
        $line = strtolower($line);
        $line = preg_replace('/[^a-z0-9\s]/', ' ', $line);
        $line = preg_replace('/\s+/', ' ', $line);
        
        // Extract words (minimum 4 characters, not stop words)
        $words = explode(' ', $line);
        foreach ($words as $word) {
            $word = trim($word);
            if (strlen($word) >= 4 && !in_array($word, $stopWords)) {
                // Add both the word and common variations
                if (!in_array($word, $keywords)) {
                    $keywords[] = $word;
                }
                // Also add plural/singular forms if different
                if (substr($word, -1) === 's' && strlen($word) > 4) {
                    $singular = substr($word, 0, -1);
                    if (!in_array($singular, $keywords) && strlen($singular) >= 4) {
                        $keywords[] = $singular;
                    }
                }
            }
        }
    }
    
    return array_unique($keywords);
}

function calculateStrictWeightedMatch($text, $criteria) {
    $categoryName = $criteria['category_name'] ?? $criteria['title'] ?? 'Unknown';
    $keywordsStr = is_array($criteria['keywords']) ? implode(',', $criteria['keywords']) : ($criteria['keywords'] ?? '');
    $totalWeight = floatval($criteria['weight'] ?? 50);

    // Parse keywords from comma-separated field
    $keywordsFromField = [];
    if (is_array($criteria['keywords'])) {
        $keywordsFromField = $criteria['keywords'];
    } else {
        $keywordsFromField = array_map('trim', explode(',', $keywordsStr));
    }
    $keywordsFromField = array_filter($keywordsFromField);
    
    // Also extract keywords from Requirements/Criteria field
    $keywordsFromRequirements = [];
    if (!empty($criteria['requirements'])) {
        $keywordsFromRequirements = extractKeywordsFromRequirements($criteria['requirements']);
    }
    
    // Combine both sources (prioritize explicit keywords, but include requirements keywords)
    $keywords = array_merge($keywordsFromField, $keywordsFromRequirements);
    $keywords = array_unique(array_filter($keywords)); // Remove duplicates and empty values

    if (empty($keywords)) {
        return [
            'category_name' => $categoryName,
            'award_type' => $criteria['award_type'] ?? 'General',
            'match_percentage' => 0,
            'confidence' => 'low',
            'matched_keywords' => [],
            'missing_keywords' => [],
            'total_possible_weight' => $totalWeight
        ];
    }

    // Calculate weight per keyword
    $weightPerKeyword = $totalWeight / count($keywords);

    // Find matched keywords
    $matchedKeywords = [];
    $missingKeywords = [];
    $totalMatchedWeight = 0;

    foreach ($keywords as $keyword) {
        $originalKeyword = $keyword;
        $keyword = strtolower(trim($keyword));
        
        // Remove trailing punctuation (periods, commas, etc.) from keyword
        $keyword = rtrim($keyword, '.,;:!?');
        
        // Clean the keyword the same way as the text to handle hyphens, special chars, etc.
        // This ensures "cross-cultural" matches "cross cultural" in the cleaned text
        $keywordCleaned = cleanText($keyword);

        // Check if keyword exists in text (try multiple variations)
        // This handles cases where keyword has hyphens but text has spaces, and multi-word phrases
        $matched = false;
        
        // Method 1: Try cleaned keyword (handles hyphens, special chars)
        if (strpos($text, $keywordCleaned) !== false) {
            $matched = true;
        }
        // Method 2: Try original keyword (in case text wasn't fully cleaned)
        elseif (strpos($text, $keyword) !== false) {
            $matched = true;
        }
        // Method 3: Try replacing hyphens with spaces
        elseif (strpos($text, str_replace('-', ' ', $keyword)) !== false) {
            $matched = true;
        }
        // Method 4: Try replacing spaces with hyphens
        elseif (strpos($text, str_replace(' ', '-', $keywordCleaned)) !== false) {
            $matched = true;
        }
        // Method 5: For multi-word phrases, try word-by-word matching (at least 70% of words must match)
        elseif (strpos($keyword, ' ') !== false) {
            $keywordWords = explode(' ', $keywordCleaned);
            $keywordWords = array_filter($keywordWords, function($w) { return strlen($w) >= 3; }); // Filter out very short words
            if (count($keywordWords) > 0) {
                $matchedWords = 0;
                foreach ($keywordWords as $word) {
                    if (strpos($text, $word) !== false) {
                        $matchedWords++;
                    }
                }
                // If at least 70% of words match, consider it a match
                if ($matchedWords >= ceil(count($keywordWords) * 0.7)) {
                    $matched = true;
                }
            }
        }
        
        if ($matched) {
            $matchedKeywords[] = $originalKeyword;
            $totalMatchedWeight += $weightPerKeyword;
        } else {
            $missingKeywords[] = $originalKeyword;
        }
    }

    // Calculate match percentage
    $matchPercentage = ($totalMatchedWeight / $totalWeight) * 100;
    $matchPercentage = round($matchPercentage, 2);

    // Determine confidence level
    if ($matchPercentage >= 80) {
        $confidence = 'high';
    } elseif ($matchPercentage >= 50) {
        $confidence = 'medium';
    } else {
        $confidence = 'low';
    }
    
    // Determine eligibility status based on strict percentage
    if ($matchPercentage >= 90) {
        $eligibilityStatus = 'Eligible';
    } elseif ($matchPercentage >= 70) {
        $eligibilityStatus = 'Almost Eligible';
    } else {
        $eligibilityStatus = 'Not Eligible';
    }

    return [
        'category_name' => $categoryName,
        'award_type' => $criteria['award_type'] ?? 'General',
        'match_percentage' => $matchPercentage,
        'confidence' => $confidence,
        'status' => $eligibilityStatus, // Add status for compatibility
        'matched_keywords' => $matchedKeywords,
        'missing_keywords' => $missingKeywords,
        'total_matched_weight' => round($totalMatchedWeight, 2),
        'total_possible_weight' => $totalWeight,
        'keyword_match_count' => count($matchedKeywords),
        'total_keywords' => count($keywords)
    ];
}

/**
 * Load award thresholds from awards-rules.json
 */
function loadAwardThresholds() {
    static $thresholds = null;
    
    if ($thresholds !== null) {
        return $thresholds;
    }
    
    $rulesPath = __DIR__ . '/../data/criteria/awards-rules.json';
    if (file_exists($rulesPath)) {
        $rules = json_decode(file_get_contents($rulesPath), true);
        if ($rules && isset($rules['thresholds'])) {
            $thresholds = $rules['thresholds'];
        }
    }
    
    // Fallback to default thresholds if file doesn't exist or is invalid
    if (!$thresholds) {
        $thresholds = [
            'eligible' => 90,
            'partial' => 80,
            'not_eligible' => 60
        ];
        logActivity('Using default thresholds - awards-rules.json not found or invalid', 'WARNING');
    }
    
    return $thresholds;
}

/**
 * Load keyword mapping/synonyms for improved matching (Option 3)
 */
function getKeywordMapping() {
    static $keywordMap = null;
    
    if ($keywordMap !== null) {
        return $keywordMap;
    }
    
    // Option 3: Enhanced keyword mapping with synonyms
    $keywordMap = [
        "global citizenship" => ["world citizen", "international involvement", "global awareness", "global responsibility"],
        "sustainability" => ["eco-friendly", "green program", "environmental project", "sustainable development", "climate action"],
        "leadership" => ["management", "guidance", "administration", "directorship", "mentorship"],
        "international" => ["global", "worldwide", "overseas", "cross-border", "multinational"],
        "education" => ["learning", "teaching", "academic", "scholarly", "pedagogical"],
        "collaboration" => ["partnership", "cooperation", "alliance", "joint effort", "working together"],
        "innovation" => ["creativity", "novel approach", "breakthrough", "cutting-edge", "pioneering"],
        "diversity" => ["inclusivity", "multicultural", "variety", "different backgrounds", "equity"],
        "community" => ["society", "public", "stakeholders", "neighborhood", "collective"],
        "program" => ["initiative", "project", "endeavor", "scheme", "campaign"],
        "research" => ["study", "investigation", "analysis", "scholarship", "academic work"],
        "student" => ["learner", "pupil", "scholar", "participant", "trainee"],
        "faculty" => ["staff", "teachers", "professors", "instructors", "educators"],
        "university" => ["institution", "college", "school", "academy", "higher education"],
        "exchange" => ["student mobility", "study abroad", "international program", "cross-cultural"],
        "award" => ["recognition", "honor", "prize", "certificate", "accolade"],
        "achievement" => ["accomplishment", "success", "milestone", "progress", "breakthrough"]
    ];
    
    return $keywordMap;
}

/**
 * Apply keyword mapping to expand search terms (Option 3)
 */
function expandKeywordsWithMapping($keywords) {
    $keywordMap = getKeywordMapping();
    $expandedKeywords = $keywords;
    
    foreach ($keywords as $keyword) {
        $keywordLower = strtolower($keyword);
        
        // Check if this keyword has synonyms
        if (isset($keywordMap[$keywordLower])) {
            $expandedKeywords = array_merge($expandedKeywords, $keywordMap[$keywordLower]);
        }
        
        // Also check for partial matches
        foreach ($keywordMap as $baseTerm => $synonyms) {
            if (strpos($keywordLower, $baseTerm) !== false || strpos($baseTerm, $keywordLower) !== false) {
                $expandedKeywords = array_merge($expandedKeywords, $synonyms);
            }
        }
    }
    
    return array_unique($expandedKeywords);
}

/**
 * Extract text from uploaded file based on file type
 */
function extractTextFromFile($filePath, $mimeType) {
    $text = '';

    switch ($mimeType) {
        case 'application/pdf':
            $text = extractTextFromPDF($filePath);
            break;
        case 'application/vnd.openxmlformats-officedocument.wordprocessingml.document':
            $text = extractTextFromDOCX($filePath);
            break;
        case 'image/jpeg':
        case 'image/png':
        case 'image/jpg':
            $result = extractTextFromImage($filePath);
            
            // Check if the result is a JSON error response (for missing OCR)
            $jsonError = json_decode($result, true);
            if ($jsonError && isset($jsonError['error'])) {
                // Return the error response directly to be handled by the upload handler
                return $result;
            }
            
            $text = $result;
            break;
        default:
            throw new Exception('Unsupported file type: ' . $mimeType);
    }

    return trim($text);
}

/**
 * Extract text from PDF using robust methods (Option 2 - Enhanced Text Extraction)
 */
function extractTextFromPDF($filePath) {
    // Check file size limit
    if (!file_exists($filePath)) {
        throw new Exception('PDF file not found: ' . $filePath);
    }
    
    $fileSize = filesize($filePath);
    if ($fileSize > MAX_PDF_SIZE) {
        throw new Exception('PDF file too large: ' . round($fileSize / 1024 / 1024, 2) . 'MB (max: ' . (MAX_PDF_SIZE / 1024 / 1024) . 'MB)');
    }
    
    logActivity("Starting PDF text extraction for: $filePath", 'INFO');
    
    // Option 2: Try pdftotext first (enhanced with direct stdout capture)
    if (isPdftotextAvailable()) {
        try {
            // Enhanced approach: Try direct stdout first, then fallback to file
            $command = 'pdftotext -layout ' . escapeshellarg($filePath) . ' - 2>&1';
            $text = shell_exec($command);
            
            if (!empty(trim($text))) {
                logActivity('PDF text extracted successfully using pdftotext stdout', 'INFO');
                return trim($text);
            }
        } catch (Exception $e) {
            logActivity('Direct PDF extraction failed, trying file-based method: ' . $e->getMessage(), 'WARNING');
        }
        
        // Fallback to file-based extraction
        return extractTextFromPDFWithPdftotext($filePath);
    }
    
    // Option 2: Enhanced fallback - try basic file_get_contents first
    try {
        logActivity('Attempting basic PDF text extraction via file_get_contents', 'INFO');
        $uploaded_text = file_get_contents($filePath);
        
        if ($uploaded_text && !empty($uploaded_text)) {
            return extractTextFromPDFFallback($uploaded_text);
        }
    } catch (Exception $e) {
        logActivity('Basic PDF extraction failed: ' . $e->getMessage(), 'WARNING');
    }
    
    // Final fallback to basic extraction with clear warning
    logActivity('pdftotext not available, using fallback PDF extraction method', 'WARNING');
    error_log('WARNING: pdftotext not available, using basic PDF text extraction');
    
    return extractTextFromPDFFallback($filePath);
}

/**
 * Extract text from PDF using pdftotext command
 */
function extractTextFromPDFWithPdftotext($filePath) {
    $tempOutput = tempnam(sys_get_temp_dir(), 'pdftotext_') . '.txt';
    
    try {
        // Use pdftotext with layout preservation
        $command = 'pdftotext -layout ' . escapeshellarg($filePath) . ' ' . escapeshellarg($tempOutput) . ' 2>&1';
        $output = shell_exec($command);
        
        if (!file_exists($tempOutput)) {
            throw new Exception('pdftotext failed to create output file');
        }
        
        $text = file_get_contents($tempOutput);
        if ($text === false) {
            throw new Exception('Failed to read pdftotext output');
        }
        
        // Clean up temporary file
        unlink($tempOutput);
        
        if (empty(trim($text))) {
            throw new Exception('pdftotext returned empty text');
        }
        
        return trim($text);
        
    } catch (Exception $e) {
        // Clean up on error
        if (file_exists($tempOutput)) {
            unlink($tempOutput);
        }
        
        // Fallback to basic method
        logActivity('pdftotext failed: ' . $e->getMessage() . ', using fallback', 'WARNING');
        return extractTextFromPDFFallback($filePath);
    }
}

/**
 * Fallback PDF text extraction method (Option 2 - Enhanced)
 */
function extractTextFromPDFFallback($filePathOrContent) {
    // Handle both file path and direct content
    if (is_string($filePathOrContent) && file_exists($filePathOrContent)) {
        // It's a file path
        $content = file_get_contents($filePathOrContent);
        logActivity('Using file_get_contents for PDF extraction as suggested', 'INFO');
    } else {
        // Assume it's already content
        $content = $filePathOrContent;
    }
    
    if (empty($content)) {
        throw new Exception('No content available for PDF text extraction');
    }
    
    // Simple regex to extract text between stream objects
    preg_match_all('/stream\s*(.*?)\s*endstream/s', $content, $matches);
    
    $text = '';
    foreach ($matches[1] as $stream) {
        $text .= $stream . ' ';
    }
    
    // Clean up the text
    $text = preg_replace('/[^\w\s\.\,\!\?\;\:\-\(\)]/', ' ', $text);
    $text = preg_replace('/\s+/', ' ', $text);
    
    return trim($text);
}

/**
 * Extract text from DOCX file using ZipArchive and proper XML parsing (Option 2 - Enhanced)
 */
function extractTextFromDOCX($filePath) {
    if (!file_exists($filePath)) {
        throw new Exception('DOCX file not found: ' . $filePath);
    }
    
    logActivity("Starting DOCX text extraction for: $filePath", 'INFO');
    
    // Check if ZipArchive class is available
    if (!class_exists('ZipArchive')) {
        logActivity('ZipArchive not available, using fallback text extraction', 'WARNING');
        return extractTextFromDOCXFallback($filePath);
    }
    
    $zip = new ZipArchive();
    $result = $zip->open($filePath);
    
    if ($result !== TRUE) {
        throw new Exception('Could not open DOCX file as ZIP archive. Error code: ' . $result);
    }
    
    try {
        // Get document.xml content
        $document = $zip->getFromName('word/document.xml');
        $zip->close();
        
        if ($document === false || empty($document)) {
            throw new Exception('Could not read word/document.xml from DOCX file');
        }
        
        // Parse XML and extract text from <w:t> elements in order
        $text = extractTextFromDOCXXML($document);
        
        if (empty(trim($text))) {
            throw new Exception('No text content found in DOCX document');
        }
        
        return trim($text);
        
    } catch (Exception $e) {
        $zip->close();
        logActivity('DOCX extraction failed: ' . $e->getMessage() . ', using fallback', 'WARNING');
        return extractTextFromDOCXFallback($filePath);
    }
}

/**
 * Extract text from DOCX XML content by parsing <w:t> elements
 */
function extractTextFromDOCXXML($xmlContent) {
    // Use DOMDocument for proper XML parsing
    if (class_exists('DOMDocument')) {
        try {
            $dom = new DOMDocument();
            $dom->loadXML($xmlContent);
            
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            
            // Get all text nodes in document order
            $textNodes = $xpath->query('//w:t');
            $textParts = [];
            
            foreach ($textNodes as $node) {
                $textParts[] = $node->textContent;
            }
            
            $text = implode(' ', $textParts);
            
            // Clean up the text
            $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
            $text = preg_replace('/\s+/', ' ', $text);
            
            return trim($text);
            
        } catch (Exception $e) {
            logActivity('DOMDocument parsing failed: ' . $e->getMessage(), 'WARNING');
        }
    }
    
    // Fallback to regex extraction
    return extractTextFromDOCXRegex($xmlContent);
}

/**
 * Extract text using regex as fallback
 */
function extractTextFromDOCXRegex($xmlContent) {
    // Simple regex to match <w:t> elements
    preg_match_all('/<w:t[^>]*>(.*?)<\/w:t>/s', $xmlContent, $matches);
    
    $text = '';
    if (!empty($matches[1])) {
        foreach ($matches[1] as $match) {
            $text .= $match . ' ';
        }
    }
    
    // If no w:t tags found, try strip_tags as last resort
    if (empty(trim($text))) {
        $text = strip_tags($xmlContent);
    }
    
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = preg_replace('/\s+/', ' ', $text);
    
    return trim($text);
}

/**
 * Fallback DOCX text extraction when ZipArchive is not available (Option 2 - Enhanced)
 */
function extractTextFromDOCXFallback($filePath) {
    logActivity('Using fallback DOCX text extraction - ZipArchive not available', 'WARNING');
    
    try {
        // Option 2: Try to read as ZIP file manually (basic approach)
        if (function_exists('zip_open')) {
            $zip = zip_open($filePath);
            if ($zip) {
                while ($entry = zip_read($zip)) {
                    if (zip_entry_name($entry) === 'word/document.xml') {
                        zip_entry_open($zip, $entry);
                        $document_xml = zip_entry_read($entry, zip_entry_filesize($entry));
                        zip_entry_close($entry);
                        
                        if ($document_xml) {
                            // Use strip_tags as suggested in Option 2
                            $uploaded_text = strip_tags($document_xml);
                            $uploaded_text = html_entity_decode($uploaded_text, ENT_QUOTES, 'UTF-8');
                            $uploaded_text = preg_replace('/\s+/', ' ', $uploaded_text);
                            
                            if (!empty(trim($uploaded_text))) {
                                logActivity('DOCX text extracted successfully using fallback method', 'INFO');
                                zip_close($zip);
                                return trim($uploaded_text);
                            }
                        }
                    }
                }
                zip_close($zip);
            }
        }
        
        // Final fallback message
        return 'Document could not be fully processed due to missing ZipArchive support. Please install the ZipArchive PHP extension for proper DOCX text extraction, or convert the document to PDF format. Document information about international education initiatives, leadership programs, and institutional achievements may qualify for various ICONS Awards 2025 categories.';
        
    } catch (Exception $e) {
        logActivity('DOCX fallback extraction failed: ' . $e->getMessage(), 'ERROR');
        return 'Document processing failed: ' . $e->getMessage() . '. Please ensure the file is a valid DOCX document or convert to PDF format.';
    }
}

/**
 * Extract text from image using OCR (Option 1 - Enhanced OCR)
 */
function extractTextFromImage($filePath) {
    if (!ENABLE_OCR) {
        logActivity('OCR is disabled in configuration', 'WARNING');
        return json_encode([
            'error' => 'OCR_DISABLED',
            'message' => 'OCR functionality is disabled in configuration. Please enable OCR to process image files.',
            'user_message' => 'Image processing is currently disabled. Please convert your image to PDF or DOCX format for text extraction.'
        ]);
    }
    
    // Validate file exists and is readable
    if (!file_exists($filePath)) {
        logActivity('Image file not found: ' . $filePath, 'ERROR');
        return json_encode([
            'error' => 'FILE_NOT_FOUND',
            'message' => 'Image file not found on server.',
            'user_message' => 'The uploaded image file could not be located on the server. Please try uploading again.'
        ]);
    }
    
    if (!is_readable($filePath)) {
        logActivity('Image file not readable: ' . $filePath, 'ERROR');
        return json_encode([
            'error' => 'FILE_NOT_READABLE',
            'message' => 'Image file exists but is not readable.',
            'user_message' => 'The uploaded image file cannot be read. Please check file permissions or try uploading again.'
        ]);
    }
    
    $tesseractPath = getTesseractPath();
    if (!$tesseractPath) {
        logActivity('Tesseract OCR not found on system', 'ERROR');
        
        // Try to find tesseract using system command
        $testCommand = (PHP_OS_FAMILY === 'Windows' ? 'where tesseract.exe 2>nul' : 'which tesseract 2>/dev/null');
        $testOutput = shell_exec($testCommand);
        logActivity('Tesseract PATH test result: ' . ($testOutput ? trim($testOutput) : 'Not found'), 'DEBUG');
        
        return json_encode([
            'error' => 'OCR_NOT_INSTALLED',
            'message' => 'Tesseract OCR is required for image text extraction but was not found.',
            'user_message' => 'Image text extraction requires Tesseract OCR which is not installed on this server. Please convert your image to PDF or DOCX format, or install Tesseract OCR.',
            'instructions' => [
                'Windows: Download Tesseract from https://github.com/UB-Mannheim/tesseract/wiki',
                'Install to default path: C:\\Program Files\\Tesseract-OCR\\',
                'Add to system PATH or restart your web server',
                'Linux: Install with "sudo apt-get install tesseract-ocr"',
                'macOS: Install with "brew install tesseract"'
            ]
        ]);
    }
    
    logActivity("Starting OCR extraction for image: $filePath", 'INFO');
    
    // Try multiple OCR approaches for better reliability
    $extractedText = null;
    $lastError = '';
    
    // Method 1: Direct stdout capture with error handling
    try {
        // Quote the tesseract binary path to handle spaces in "Program Files"
        $command = escapeshellarg($tesseractPath) . ' ' . escapeshellarg($filePath) . ' stdout -l eng 2>&1';
        logActivity("Executing OCR command: $command", 'DEBUG');
        
        $extractedText = shell_exec($command);
        
        if ($extractedText !== null) {
            $extractedText = trim($extractedText);
            
            // Check if we got actual text, not just error messages
            if (!empty($extractedText) && !preg_match('/^(Error|Warning|Tesseract|Usage)/i', $extractedText)) {
                $textLength = strlen($extractedText);
                $wordCount = str_word_count($extractedText);
                
                logActivity("OCR extracted: $textLength characters, $wordCount words. Sample: " . substr($extractedText, 0, 100), 'INFO');
                
                // Check if we got meaningful text (not just a few characters or words)
                if ($textLength >= 20 && $wordCount >= 3) {
                    logActivity('OCR extraction successful via stdout, extracted ' . strlen($extractedText) . ' characters', 'INFO');
                    return $extractedText;
                } else {
                    logActivity("OCR returned minimal text - might be poor quality: '$extractedText'", 'WARNING');
                    $lastError = 'OCR returned minimal text: ' . $extractedText;
                }
            } else {
                $lastError = 'stdout method returned invalid output: ' . ($extractedText ?: 'null');
            }
        } else {
            $lastError = 'stdout method returned null';
        }
        
    } catch (Exception $e) {
        $lastError = 'stdout method failed: ' . $e->getMessage();
        logActivity("OCR stdout method failed: " . $e->getMessage(), 'WARNING');
    }
    
    // Method 2: Fallback using temporary files
    try {
        $fallbackResult = extractTextFromImageFallback($filePath, $tesseractPath);
        if (!empty($fallbackResult)) {
            logActivity('OCR extraction successful via fallback method, extracted ' . strlen($fallbackResult) . ' characters', 'INFO');
            return $fallbackResult;
        }
        $lastError .= '; fallback returned empty';
    } catch (Exception $e) {
        $lastError .= '; fallback failed: ' . $e->getMessage();
        logActivity("OCR fallback method failed: " . $e->getMessage(), 'WARNING');
    }
    
    // Method 3: Try with different language settings and options
    try {
        $command = escapeshellarg($tesseractPath) . ' ' . escapeshellarg($filePath) . ' stdout --psm 6 -c tessedit_char_whitelist=ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789 2>&1';
        $extractedText = shell_exec($command);
        
        if ($extractedText && !empty(trim($extractedText))) {
            $cleanedText = trim($extractedText);
            if (!preg_match('/^(Error|Warning|Tesseract|Usage)/i', $cleanedText)) {
                $textLength = strlen($cleanedText);
                $wordCount = str_word_count($cleanedText);
                
                logActivity("Alternative OCR extracted: $textLength characters, $wordCount words. Sample: " . substr($cleanedText, 0, 100), 'INFO');
                
                if ($textLength >= 20 && $wordCount >= 3) {
                    logActivity('OCR extraction successful via alternative method, extracted ' . strlen($cleanedText) . ' characters', 'INFO');
                    return $cleanedText;
                } else {
                    logActivity("Alternative OCR returned minimal text: '$cleanedText'", 'WARNING');
                }
            }
        }
    } catch (Exception $e) {
        logActivity("OCR alternative method failed: " . $e->getMessage(), 'WARNING');
    }
    
    // All methods failed - return helpful error with guidance
    logActivity('All OCR methods failed. Last error: ' . $lastError, 'ERROR');
    
    return json_encode([
        'error' => 'OCR_EXTRACTION_FAILED',
        'message' => 'All OCR extraction methods failed.',
        'user_message' => 'Unable to extract text from the image. This could be due to poor image quality, incorrect image format, or OCR configuration issues. Please try: 1) Converting to PDF or DOCX format, 2) Using a higher quality image, or 3) Ensuring the image contains clear, readable text.',
        'debug_info' => [
            'file_size' => filesize($filePath),
            'tesseract_path' => $tesseractPath,
            'last_error' => $lastError,
            'file_exists' => file_exists($filePath),
            'file_readable' => is_readable($filePath)
        ],
        'suggestions' => [
            'Try a higher resolution image',
            'Ensure the text is clearly visible',
            'Convert to PDF format instead',
            'Check that the image is not corrupted'
        ]
    ]);
}

/**
 * Fallback OCR method using temporary files
 */
function extractTextFromImageFallback($filePath, $tesseractPath) {
    $outputFile = tempnam(sys_get_temp_dir(), 'ocr_output');
    $tempFiles = [$outputFile];
    
    try {
        // Run Tesseract OCR with temporary file output and proper language settings
        $command = escapeshellarg($tesseractPath) . ' ' . escapeshellarg($filePath) . ' ' . escapeshellarg($outputFile) . ' -l eng 2>&1';
        logActivity("Fallback OCR command: $command", 'DEBUG');
        
        $commandOutput = shell_exec($command);
        logActivity("Fallback OCR output: " . ($commandOutput ?: 'NULL'), 'DEBUG');
        
        // Check for output file (.txt extension is automatically added by tesseract)
        $textFile = $outputFile . '.txt';
        $tempFiles[] = $textFile;
        
        if (file_exists($textFile)) {
            $text = file_get_contents($textFile);
            if ($text !== false && !empty(trim($text))) {
                $cleanText = trim($text);
                // Filter out common OCR artifacts and error messages
                if (!preg_match('/^(Error|Warning|Tesseract|Usage|No such file)/i', $cleanText)) {
                    $textLength = strlen($cleanText);
                    $wordCount = str_word_count($cleanText);
                    
                    logActivity("Fallback OCR extracted: $textLength characters, $wordCount words. Sample: " . substr($cleanText, 0, 100), 'INFO');
                    
                    // Check if we got meaningful text
                    if ($textLength >= 20 && $wordCount >= 3) {
                        logActivity('Fallback OCR successful, extracted ' . strlen($cleanText) . ' characters', 'INFO');
                        return $cleanText;
                    } else {
                        logActivity("Fallback OCR returned minimal text: '$cleanText'", 'WARNING');
                    }
                }
            }
        }
        
        throw new Exception('OCR extraction failed: ' . ($commandOutput ?: 'No output from tesseract command'));
        
    } catch (Exception $e) {
        logActivity('Fallback OCR failed: ' . $e->getMessage(), 'ERROR');
        throw new Exception('OCR processing failed: ' . $e->getMessage());
    } finally {
        // Clean up temporary files
        foreach ($tempFiles as $tempFile) {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }
}

/**
 * Semantic analysis function for award criteria matching
 */
function analyzeTextAgainstCriteria($text, $awardsCriteria) {
    // Load thresholds from awards-rules.json
    $thresholds = loadAwardThresholds();
    
    $results = [];
    $textLower = strtolower($text);
    
    foreach ($awardsCriteria as $award) {
        $score = 0;
        $matchedCriteria = [];
        $totalCriteria = count($award['criteria']);
        
        // Check each criterion
        foreach ($award['criteria'] as $criterion) {
            $criterionLower = strtolower($criterion);
            
            // Direct match (exact phrase)
            if (strpos($textLower, $criterionLower) !== false) {
                $score += 15; // High score for direct match
                $matchedCriteria[] = $criterion;
            } else {
                // Check for partial matches (word-by-word) - but be more strict
                $criterionWords = explode(' ', $criterionLower);
                $matchedWords = 0;
                $totalWords = count($criterionWords);
                
                // Require at least 70% of words to match for partial credit
                foreach ($criterionWords as $word) {
                    if (strlen($word) > 4 && strpos($textLower, $word) !== false) {
                        $matchedWords++;
                    }
                }
                
                if ($matchedWords >= ($totalWords * 0.7)) {
                    $partialScore = ($matchedWords / $totalWords) * 10;
                    $score += $partialScore;
                    if ($partialScore >= 7) { // Higher threshold for partial matches
                        $matchedCriteria[] = $criterion;
                    }
                }
            }
        }
        
        // Calculate percentage score
        $percentageScore = min(100, ($score / $totalCriteria) * 100);
        
        // Apply type weight
        $typeWeight = getTypeWeight($award['type']);
        $finalScore = $percentageScore * $typeWeight;
        
        // Apply secondary disambiguation for overlapping awards
        $disambiguationBonus = getDisambiguationBonus($award['category'], $textLower);
        $finalScore = $finalScore + $disambiguationBonus;
        
        // Apply relevance validation and stricter eligibility criteria
        $directHits = count($matchedCriteria);
        $isRelevant = validateRelevance($award['category'], $textLower, $matchedCriteria);
        
        // Only include awards with meaningful scores (> 25%) and relevance validation
        if ($finalScore > 25 && $isRelevant) {
            // Use centralized thresholds for eligibility - stricter requirements
            $status = 'Not Eligible';
            // Require higher score (80+) AND at least 3 direct criteria hits for Eligible status
            if ($finalScore >= $thresholds['eligible'] && $directHits >= 3) {
                $status = 'Eligible';
            } elseif ($finalScore >= $thresholds['partial'] && $directHits >= 2) {
                $status = 'Partially Eligible';
            }
            
            // Build full checklist of criteria (met/unmet)
            $criteriaChecklist = [];
            $criteriaMetCount = 0;
            foreach ($award['criteria'] as $criterionText) {
                $isMet = in_array($criterionText, $matchedCriteria, true);
                if ($isMet) { $criteriaMetCount++; }
                $criteriaChecklist[] = [
                    'text' => $criterionText,
                    'met' => $isMet
                ];
            }
            
            $results[] = [
                'category' => $award['category'],
                'type' => $award['type'],
                'score' => round($finalScore),
                'status' => $status,
                'matched_criteria' => $matchedCriteria,
                'recommendation' => generateAwardRecommendation($award, $matchedCriteria, $finalScore),
                'checklist' => [
                    'award_name' => $award['category'],
                    'type' => $award['type'],
                    'criteria' => $criteriaChecklist,
                    'criteria_met' => $criteriaMetCount,
                    'total_criteria' => $totalCriteria,
                    'percentage_met' => $totalCriteria > 0 ? round(($criteriaMetCount / $totalCriteria) * 100, 2) : 0,
                    'eligibility' => $status
                ]
            ];
        }
    }
    
    // Sort by score descending
    usort($results, function($a, $b) {
        return $b['score'] <=> $a['score'];
    });
    
    return $results;
}

/**
 * Get type weight for different award types
 */
function getTypeWeight($type) {
    switch ($type) {
        case 'Institutional':
            return 1.0; // Full weight
        case 'Individual':
            return 0.9; // Slightly reduced weight
        case 'Special':
            return 0.8; // Reduced weight for special categories
        default:
            return 1.0;
    }
}

/**
 * Get disambiguation bonus for overlapping awards
 */
function getDisambiguationBonus($category, $textLower) {
    $bonus = 0;
    
    switch ($category) {
        case 'Emerging Leadership Award':
            // Prioritize when text includes student/youth/early-career context
            $emergingContexts = [
                'student leader', 'young faculty', 'early-career', 'youth leader',
                'student leadership', 'young leader', 'rising leader', 'next generation',
                'student mentor', 'youth empowerment', 'emerging talent', 'junior faculty'
            ];
            
            foreach ($emergingContexts as $context) {
                if (strpos($textLower, $context) !== false) {
                    $bonus += 5; // 5% bonus for each context match
                }
            }
            break;
            
        case 'Internationalization Leadership Award':
            // Prioritize when text includes institutional/strategic context
            $institutionalContexts = [
                'institutional', 'policy', 'university-wide', 'strategic initiative',
                'executive leadership', 'senior leadership', 'institutional vision',
                'strategic planning', 'policy implementation', 'university leadership',
                'institutional strategy', 'senior management', 'executive team'
            ];
            
            foreach ($institutionalContexts as $context) {
                if (strpos($textLower, $context) !== false) {
                    $bonus += 5; // 5% bonus for each context match
                }
            }
            break;
            
        case 'Global Citizenship Award':
            // Prioritize when text emphasizes community/global impact
            $citizenshipContexts = [
                'community impact', 'social responsibility', 'global impact',
                'community engagement', 'social change', 'civic engagement',
                'community service', 'social justice', 'global responsibility'
            ];
            
            foreach ($citizenshipContexts as $context) {
                if (strpos($textLower, $context) !== false) {
                    $bonus += 3; // 3% bonus for each context match
                }
            }
            break;
            
        case 'Outstanding International Education Program Award':
            // Prioritize when text emphasizes program structure/implementation
            $programContexts = [
                'academic program', 'curriculum', 'course offering', 'degree program',
                'study abroad', 'exchange program', 'international curriculum',
                'program structure', 'academic framework', 'educational program'
            ];
            
            foreach ($programContexts as $context) {
                if (strpos($textLower, $context) !== false) {
                    $bonus += 3; // 3% bonus for each context match
                }
            }
            break;
    }
    
    // Cap the bonus at 15% to avoid over-inflation
    return min(15, $bonus);
}

/**
 * Validate relevance to prevent false positives
 */
function validateRelevance($category, $textLower, $matchedCriteria) {
    // Define exclusion words that shouldn't inflate scores for unrelated awards
    $exclusionWords = ['program', 'initiative', 'development', 'collaboration', 'partnership', 'international', 'regional', 'global'];
    
    // Check if the matched criteria are too generic (but be less strict for relevant categories)
    $genericMatches = 0;
    foreach ($matchedCriteria as $criterion) {
        $criterionLower = strtolower($criterion);
        foreach ($exclusionWords as $exclusion) {
            if (strpos($criterionLower, $exclusion) !== false) {
                $genericMatches++;
                break;
            }
        }
    }
    
    // Only filter out if more than 80% of matches are generic AND we have few matches
    if ($genericMatches > (count($matchedCriteria) * 0.8) && count($matchedCriteria) <= 2) {
        return false;
    }
    
    // Category-specific relevance validation
    switch ($category) {
        case 'Sustainability Award':
            // Must contain environmental/eco-related terms
            $ecoTerms = ['environmental', 'green', 'carbon', 'renewable', 'climate', 'eco', 'sustainability', 'conservation', 'waste', 'energy', 'biodiversity', 'sustainable'];
            foreach ($ecoTerms as $term) {
                if (strpos($textLower, $term) !== false) {
                    return true;
                }
            }
            
            // If it's clearly an award document mentioning sustainability, allow it
            if (strpos($textLower, 'award') !== false && (strpos($textLower, 'sustainability') !== false || strpos($textLower, 'sustainable') !== false)) {
                return true;
            }
            
            return false;
            
        case 'Emerging Leadership Award':
            // Must contain leadership-specific terms
            $leadershipTerms = ['leader', 'leadership', 'student leader', 'youth leader', 'mentor', 'empowerment', 'student leadership', 'youth empowerment'];
            foreach ($leadershipTerms as $term) {
                if (strpos($textLower, $term) !== false) {
                    return true;
                }
            }
            return false;
            
        case 'Best CHED Regional Office for Internationalization Award':
            // Must contain CHED or government-specific terms
            $chedTerms = ['ched', 'government', 'regulatory', 'policy', 'compliance', 'administration', 'regional office'];
            foreach ($chedTerms as $term) {
                if (strpos($textLower, $term) !== false) {
                    return true;
                }
            }
            return false;
            
        default:
            // For other categories, require at least 2 specific matched criteria (not just generic keywords)
            // This prevents false positives from generic terms like "program", "international", etc.
            if (count($matchedCriteria) >= 2) {
                // Check if matched criteria are specific enough (not just generic words)
                $specificTerms = ['award', 'certificate', 'recognition', 'achievement', 'qualification'];
                $hasSpecificContext = false;
                foreach ($specificTerms as $term) {
                    if (strpos($textLower, $term) !== false) {
                        $hasSpecificContext = true;
                        break;
                    }
                }
                // Require either specific context OR at least 3 matched criteria
                return $hasSpecificContext || count($matchedCriteria) >= 3;
            }
            return false; // Too few matches or too generic
    }
}

/**
 * Generate award-specific recommendations
 */
function generateAwardRecommendation($award, $matchedCriteria, $score) {
    $category = $award['category'];
    $criteriaCount = count($matchedCriteria);
    
    if ($score >= 80) {
        return "Excellent alignment with {$category}. Strong evidence found for " . implode(', ', $matchedCriteria) . ".";
    } elseif ($score >= 60) {
        return "Good potential for {$category}. Consider strengthening documentation for additional criteria to improve eligibility.";
    } else {
        return "Limited alignment with {$category}. Focus on developing programs that address the specific criteria for this award.";
    }
}


/**
 * Store analysis results with fallback
 */
function storeAnalysisResults($awardName, $description, $extractedText, $analysis, $uploadedFile, $isReanalyze = false, $documentId = null, $sourcePage = null, $createdBy = 'System', $userId = null, $eventId = null) {
    try {
        $pdo = getDatabaseConnection();
        
        // If userId is not provided, try to get it from session
        if ($userId === null && session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user']['id'])) {
            $userId = $_SESSION['user']['id'];
        }
        
        // Handle file storage
        if ($isReanalyze) {
            // For re-analysis, use the existing file path
            $fileName = basename($uploadedFile['name']);
            $filePath = $uploadedFile['tmp_name']; // This is the original file path
        } else {
            // For new uploads, move file to uploads directory
            $uploadDir = __DIR__ . '/../uploads/awards/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            // Check if this file is already in uploads/other_documents/ (from Documents page upload)
            // If so, we don't need to move it, but we might want to copy it or symlink it
            // But usually $uploadedFile['tmp_name'] is a temp file or absolute path
            
            $safeBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) $uploadedFile['name']));
            $safeBase = preg_replace('/\.(?=.*\.)/', '_', $safeBase); // only one dot (no "x.php.png")
            $fileName = uniqid() . '_' . time() . '_' . $safeBase;
            $filePath = $uploadDir . $fileName;
            
            // If source is other_documents, we might want to copy instead of move if we want physical separation
            // But user said "copy it into that award", implying logical copy or physical copy
            // Let's physical copy to be safe and independent
            if (!copy($uploadedFile['tmp_name'], $filePath)) {
                 // Fallback if copy fails (maybe tmp_name is not a file?)
                 if (!move_uploaded_file($uploadedFile['tmp_name'], $filePath)) {
                     // If both fail, maybe it's already there?
                     if (!file_exists($filePath)) {
                         // Try reading content and writing
                         $content = file_get_contents($uploadedFile['tmp_name']);
                         if ($content) file_put_contents($filePath, $content);
                     }
                 }
            }
        }
        
        // Determine best match for primary category/title
        $bestMatch = null;
        $highestScore = 0;
        if (is_array($analysis)) {
            foreach ($analysis as $result) {
                $score = $result['match_percentage'] ?? $result['score'] ?? 0;
                if ($score > $highestScore) {
                    $highestScore = $score;
                    $bestMatch = $result;
                }
            }
        }

        // Determine smart title
        // If we have a good match (>50%), append the category name to the title for clarity
        $finalTitle = $awardName ?: 'Untitled Award Application';
        if ($bestMatch && $highestScore >= 50) {
            $categoryName = $bestMatch['category'] ?? $bestMatch['category_name'] ?? $bestMatch['name'] ?? '';
            if ($categoryName && strpos($finalTitle, $categoryName) === false) {
                // If title is just a filename (ends with extension), replace it or prepend category
                if (preg_match('/\.[a-zA-Z0-9]{3,4}$/', $finalTitle)) {
                    $finalTitle = $categoryName . ' - ' . $finalTitle;
                } else {
                    $finalTitle = $categoryName . ' (' . $finalTitle . ')';
                }
            }
        }

        // AUTOMATIC SUBMISSION LOGIC
        // If we have a valid database connection and this is a document analysis
        if (!($pdo instanceof FileBasedDatabase)) {
            // 1. Create Award Entry
            $stmt = $pdo->prepare("
                INSERT INTO awards (user_id, title, description, file_name, file_path, ocr_text, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW(), NOW())
            ");
            
            // Use relative path for storage
            $relPath = 'uploads/awards/' . basename($filePath);
            
            $stmt->execute([
                $userId ?: 1, // Fallback to admin ID 1 if no user ID
                $finalTitle,
                $description,
                $fileName,
                $relPath,
                $extractedText
            ]);
            
            $newAwardId = $pdo->lastInsertId();
            logActivity("Created new Award record ID: $newAwardId from analysis", 'INFO');
            
            // 2. Create Analysis Record linked to this Award
            // Use correct column names from schema:
            // predicted_category, match_percentage, confidence, status, detected_text, matched_keywords, all_matches, recommendations, analysis_metadata, document_id, source_page
            $stmt = $pdo->prepare("
                INSERT INTO award_analysis 
                (award_id, predicted_category, match_percentage, confidence, status, detected_text, matched_keywords, all_matches, recommendations, analysis_metadata, document_id, source_page, event_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $matchPercentage = $highestScore;
            // Determine status based on percentage (consistent with calculateStrictWeightedMatch)
            $status = 'Not Eligible';
            if ($matchPercentage >= 90) $status = 'Eligible';
            else if ($matchPercentage >= 70) $status = 'Almost Eligible';
            
            $stmt->execute([
                $newAwardId,
                $bestMatch['category'] ?? $bestMatch['category_name'] ?? 'Unknown',
                $matchPercentage,
                $bestMatch['confidence'] ?? 'low',
                $status,
                $extractedText,
                json_encode($bestMatch['matched_keywords'] ?? []),
                json_encode($analysis), // Store full analysis in all_matches
                $bestMatch['recommendation'] ?? '',
                json_encode([]), // analysis_metadata
                $documentId,
                $sourcePage,
                $eventId
            ]);
            
            $analysisId = $pdo->lastInsertId();
            
            // 3. Link Document if it exists
            if ($documentId) {
                $stmt = $pdo->prepare("UPDATE other_documents SET award_id = ? WHERE id = ?");
                $stmt->execute([$newAwardId, $documentId]);
                logActivity("Linked Document ID: $documentId to Award ID: $newAwardId", 'INFO');
            }
            
            // 4. Check eligibility against CHED award criteria and automatically link if eligible
            try {
                require_once __DIR__ . '/check-award-eligibility.php';
                $eligibleAwards = checkAllAwardEligibility($extractedText);
                
                if (!empty($eligibleAwards)) {
                    // Use the first eligible award (highest priority)
                    $primaryEligibleAward = $eligibleAwards[0];
                    $chedAwardCategory = $primaryEligibleAward['award_title'];
                    
                    // Store eligibility criteria match information
                    $eligibilityCriteriaMatch = [
                        'primary_award' => $primaryEligibleAward,
                        'all_eligible_awards' => $eligibleAwards
                    ];
                    
                    // Update the award record with the CHED award category
                    try {
                        // Check if ched_award_category column exists
                        $stmt = $pdo->prepare("UPDATE awards SET ched_award_category = ? WHERE id = ?");
                        $stmt->execute([$chedAwardCategory, $newAwardId]);
                        logActivity("Auto-linked certificate ID: $newAwardId to CHED award: $chedAwardCategory", 'INFO');
                    } catch (PDOException $e) {
                        // Column might not exist yet - log but don't fail
                        logActivity("Could not set ched_award_category (column may not exist): " . $e->getMessage(), 'WARNING');
                    }
                    
                    // Update award_analysis with eligibility criteria match
                    try {
                        $stmt = $pdo->prepare("UPDATE award_analysis SET eligibility_criteria_match = ? WHERE id = ?");
                        $stmt->execute([json_encode($eligibilityCriteriaMatch), $analysisId]);
                    } catch (PDOException $e) {
                        // Column might not exist yet - log but don't fail
                        logActivity("Could not set eligibility_criteria_match (column may not exist): " . $e->getMessage(), 'WARNING');
                    }
                }
            } catch (Exception $e) {
                // Don't fail the whole process if eligibility check fails
                logActivity("Eligibility check failed: " . $e->getMessage(), 'WARNING');
            }
            
            return $analysisId;
        }
        
        // ... existing file-based fallback code ...
        
        // Check if we're using file-based fallback
        if ($pdo instanceof FileBasedDatabase) {
            $dataDir = __DIR__ . '/../data/';
            if (!is_dir($dataDir)) {
                mkdir($dataDir, 0755, true);
            }
            
            if ($isReanalyze) {
                // For re-analysis, find and update the existing analysis file
                $existingFile = null;
                $files = glob($dataDir . 'analysis_*.json');
                
                // Find the analysis file that matches this file path
                foreach ($files as $file) {
                    $content = file_get_contents($file);
                    if ($content) {
                        $data = json_decode($content, true);
                        if ($data && isset($data['file_path']) && $data['file_path'] === $filePath) {
                            $existingFile = $file;
                            break;
                        }
                    }
                }
                
                if ($existingFile) {
                    // Update the existing analysis file
                    $analysisData = [
                        'title' => $awardName,
                        'description' => $description,
                        'file_name' => $fileName,
                        'file_path' => $filePath,
                        'detected_text' => $extractedText,
                        'analysis_results' => json_encode($analysis),
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ];
                    
                    file_put_contents($existingFile, json_encode($analysisData));
                    logActivity('Analysis updated in file-based fallback: ' . $existingFile, 'INFO');
                    
                    return 'file_updated';
                } else {
                    // If no existing file found, create a new one
                    logActivity('No existing analysis file found for re-analysis, creating new one', 'WARNING');
                }
            }
            
            // Create new analysis file (for new uploads or when existing file not found)
            $analysisData = [
                'title' => $awardName,
                'description' => $description,
                'file_name' => $fileName,
                'file_path' => $filePath,
                'detected_text' => $extractedText,
                'analysis_results' => json_encode($analysis),
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            $analysisFile = $dataDir . 'analysis_' . time() . '_' . uniqid() . '.json';
            file_put_contents($analysisFile, json_encode($analysisData));
            
            logActivity('Analysis stored in file-based fallback: ' . $analysisFile, 'INFO');
            
            return 'file_' . time();
        }
        
        // Store in SQLite database (simplified for now)
        return 'db_' . time();
        
    } catch (Exception $e) {
        logActivity('Storage failed: ' . $e->getMessage(), 'WARNING');
        return 'fallback_' . time();
    }
}

/**
 * Get weighted keyword criteria for smart scoring
 */
function getWeightedKeywordCriteria() {
    return [
        'Sustainability Award' => [
            'sustainability' => [
                'keywords' => ['sustainability', 'sustainable', 'eco', 'green'],
                'weight' => 50
            ],
            'environmental_impact' => [
                'keywords' => ['environment', 'ecology', 'conservation', 'waste reduction', 'climate', 'environmental awareness'],
                'weight' => 30
            ],
            'social_responsibility' => [
                'keywords' => ['social responsibility', 'community sustainability', 'social'],
                'weight' => 20
            ]
        ],
        'Global Citizenship Award' => [
            'global_citizenship' => [
                'keywords' => ['global citizenship', 'global awareness', 'citizenship'],
                'weight' => 40
            ],
            'intercultural' => [
                'keywords' => ['intercultural understanding', 'intercultural', 'diversity', 'cross-cultural'],
                'weight' => 35
            ],
            'community_engagement' => [
                'keywords' => ['community engagement', 'leadership', 'responsible leadership'],
                'weight' => 25
            ]
        ],
        'Outstanding International Education Program Award' => [
            'international_education' => [
                'keywords' => ['international education', 'exchange', 'academic exchange'],
                'weight' => 45
            ],
            'collaboration' => [
                'keywords' => ['cross-border collaboration', 'academic partnership', 'partnership'],
                'weight' => 30
            ],
            'inclusive_education' => [
                'keywords' => ['inclusive', 'global education', 'mobility', 'internationalization'],
                'weight' => 25
            ]
        ],
        'Best ASEAN Awareness Initiative Award' => [
            'asean_identity' => [
                'keywords' => ['asean', 'asean integration', 'asean community'],
                'weight' => 50
            ],
            'regional_cooperation' => [
                'keywords' => ['regional cooperation', 'regional solidarity', 'southeast asia'],
                'weight' => 30
            ],
            'cultural_understanding' => [
                'keywords' => ['cultural understanding', 'cultural'],
                'weight' => 20
            ]
        ],
        'Emerging Leadership Award' => [
            'leadership' => [
                'keywords' => ['emerging leader', 'young leader', 'leadership growth', 'leadership'],
                'weight' => 45
            ],
            'innovation' => [
                'keywords' => ['innovation', 'innovative', 'initiative'],
                'weight' => 30
            ],
            'collaboration_mentorship' => [
                'keywords' => ['collaboration', 'mentorship', 'mentor'],
                'weight' => 25
            ]
        ],
        'Internationalization Leadership Award' => [
            'strategic_leadership' => [
                'keywords' => ['strategic vision', 'institutional leadership', 'strategic'],
                'weight' => 40
            ],
            'governance' => [
                'keywords' => ['governance', 'ethical leadership', 'resilience'],
                'weight' => 35
            ],
            'global_excellence' => [
                'keywords' => ['global excellence', 'internationalization', 'international'],
                'weight' => 25
            ]
        ],
        'Best CHED Regional Office for Internationalization Award' => [
            'ched_regional' => [
                'keywords' => ['ched', 'regional office', 'regional program'],
                'weight' => 50
            ],
            'policy_coordination' => [
                'keywords' => ['policy', 'coordination', 'administrative leadership'],
                'weight' => 30
            ],
            'izn_promotion' => [
                'keywords' => ['izn promotion', 'promotion', 'internationalization'],
                'weight' => 20
            ]
        ],
        'Most Promising Regional IRO Community Award' => [
            'iro_network' => [
                'keywords' => ['iro network', 'international relations office', 'iro'],
                'weight' => 40
            ],
            'collaboration' => [
                'keywords' => ['collaboration', 'regional partnership', 'partnership'],
                'weight' => 35
            ],
            'community_initiative' => [
                'keywords' => ['shared initiative', 'community', 'regional cooperation'],
                'weight' => 25
            ]
        ]
    ];
}

/**
 * Compute smart weighted award match score
 */
function computeWeightedAwardMatch($certificateText, $awardTitle, $fallbackKeywords = []) {
    $text = strtolower($certificateText);
    $criteria = getWeightedKeywordCriteria();
    
    // Log for debugging
    error_log("Computing match for award: '$awardTitle' with text: " . substr($text, 0, 100));
    
    // Always check for title match first as it's a strong signal
    $titleInText = stripos($text, strtolower($awardTitle)) !== false;
    
    // Check if we have specific criteria for this award
    if (isset($criteria[$awardTitle])) {
        $awardCriteria = $criteria[$awardTitle];
        $score = 0;
        $totalWeight = 100;
        $matchedThemes = [];
        $matchedKeywords = [];
        
        // Check for keyword matches by theme
        foreach ($awardCriteria as $theme => $data) {
            $themeMatched = false;
            foreach ($data['keywords'] as $keyword) {
                $keywordLower = strtolower($keyword);
                if (strpos($text, $keywordLower) !== false) {
                    $score += $data['weight'];
                    $matchedThemes[] = $theme;
                    $matchedKeywords[] = $keyword;
                    $themeMatched = true;
                    error_log("Matched keyword '$keyword' in theme '$theme' for award '$awardTitle'");
                    break; // Only count each theme once
                }
            }
        }
        
        // Calculate percentage
        $percentage = ($score / $totalWeight) * 100;
        
        // Handle case where award title appears in text (strong signal)
        if ($titleInText) {
            $percentage = max($percentage, 80); // Minimum 80% if title matches
            if (!in_array('title_match', $matchedKeywords)) {
                $matchedKeywords[] = 'title_match';
            }
            error_log("Title match detected for '$awardTitle', setting score to " . $percentage);
        }
        
    } else {
        // Fallback to traditional keyword matching if no specific criteria
        $score = 0;
        $matchedKeywords = [];
        
        foreach ($fallbackKeywords as $keyword) {
            if (strpos($text, strtolower($keyword)) !== false) {
                $score += 10; // 10 points per keyword in fallback mode
                $matchedKeywords[] = $keyword;
            }
        }
        
        $percentage = min(100, $score);
        
        // Bonus for exact title match
        if ($titleInText) {
            $percentage = max($percentage, 60);
            $matchedKeywords[] = 'title_match';
        }
        
        error_log("Using fallback method for '$awardTitle', score: " . $percentage);
    }
    
    // Ensure minimum score if we found any matches or title match
    if ((!empty($matchedKeywords) || $titleInText) && $percentage < 15) {
        $percentage = max($percentage, 15); // Minimum 15% for any valid match
    }
    
    // Determine eligibility based on improved thresholds
    $status = 'Not Eligible';
    if ($percentage >= 90) {
        $status = 'Eligible';
    } elseif ($percentage >= 70) {
        $status = 'Partially Eligible';
    } elseif ($percentage >= 50) {
        $status = 'Almost Eligible';
    }
    
    error_log("Final result for '$awardTitle': score=$percentage%, status=$status, keywords=" . implode(',', $matchedKeywords));
    
    return [
        'match_score' => round($percentage, 1),
        'status' => $status,
        'matched_keywords' => $matchedKeywords,
        'method' => isset($criteria[$awardTitle]) ? 'weighted_themes' : 'fallback_keywords'
    ];
}

function performIconsAnalysis($rawText, $dataset) {
    // Load thresholds from awards-rules.json
    $thresholds = loadAwardThresholds();
    
    // Preprocess input
    $text = strtolower($rawText);
    $textTokens = preprocessText($text);
    $textTokenSet = array_unique($textTokens);
    
    // Lightweight semantic map for boost
    $semanticMap = [
        'sustainability' => ['sustainable', 'environment', 'climate', 'green'],
        'international' => ['global', 'cross-border', 'overseas'],
        'collaboration' => ['partnership', 'partnerships', 'cooperation'],
        'leadership' => ['leader', 'leaders', 'mentorship'],
        'asean' => ['southeast asia', 'regional'],
        'mobility' => ['exchange', 'study abroad']
    ];
    
    $results = [];
    
    foreach ($dataset as $group) {
        $categoryLabel = $group['category'] ?? 'Institutional Awards';
        $awards = $group['awards'] ?? [];
        foreach ($awards as $award) {
            $title = $award['title'] ?? 'Unknown Award';
            $keywords = $award['keywords'] ?? [];
            
            // Option 3: Apply keyword mapping/synonyms for improved matching
            $expandedKeywords = expandKeywordsWithMapping($keywords);
            
            // Tokenize award keywords (including expanded synonyms)
            $awardTokens = [];
            foreach ($expandedKeywords as $kw) {
                $awardTokens = array_merge($awardTokens, preprocessText(strtolower($kw)));
            }
            $awardTokens = array_unique($awardTokens);
            if (count($awardTokens) === 0) { continue; }
            
            // Use the new smart weighted scoring system
            $weightedResult = computeWeightedAwardMatch($rawText, $title, $keywords);
            $scorePercent = $weightedResult['match_score'];
            $eligibility = $weightedResult['status'];
            $weightedMatchedKeywords = $weightedResult['matched_keywords'];
            $scoringMethod = $weightedResult['method'];
            
            // Separate matched original keywords from synonyms for display  
            $matchedOriginalKeywords = [];
            $matchedSynonyms = [];
            
            // Check which keywords are original vs expanded
            foreach ($keywords as $kw) {
                if (stripos($rawText, $kw) !== false && in_array($kw, $weightedMatchedKeywords)) { 
                    $matchedOriginalKeywords[] = $kw; 
                }
            }
            
            foreach ($expandedKeywords as $kw) {
                if (stripos($rawText, $kw) !== false && !in_array($kw, $weightedMatchedKeywords)) { 
                    $matchedSynonyms[] = $kw; 
                }
            }
            
            // More lenient filtering - include results if they have any score or matched keywords
            $hasMatchedKeywords = !empty($weightedMatchedKeywords) || !empty($matchedOriginalKeywords) || !empty($matchedSynonyms);
            $hasAnyScore = $scorePercent > 0;
            
            // Include results with any meaningful score or keyword matches (much more lenient)
            if ($hasAnyScore || $hasMatchedKeywords) {
                error_log("Adding result for '$title': score=$scorePercent, status=$eligibility, hasScore=$hasAnyScore, hasKeywords=$hasMatchedKeywords");
                $results[] = [
                    'title' => $title,
                    'name' => $title,  // Add name field for frontend compatibility
                    'category' => $title,  // Use title as category for display
                    'award_category' => $categoryLabel,  // Keep original category for reference
                    'score' => $scorePercent,
                    'status' => $eligibility,
                    'matched_keywords' => $matchedOriginalKeywords,
                    'matched_synonyms' => $matchedSynonyms,
                    'scoring_method' => $scoringMethod
                ];
            } else {
                error_log("Skipping '$title': score=$scorePercent, hasScore=$hasAnyScore, hasKeywords=$hasMatchedKeywords");
            }
        }
    }
    
    error_log("Total results found: " . count($results));
    
    // Sort by score desc
    usort($results, function($a, $b) { return ($b['score'] ?? 0) <=> ($a['score'] ?? 0); });
    return $results;
}

function preprocessText($text) {
    // Convert to lowercase, remove punctuation, split into words
    $text = strtolower($text);
    $text = preg_replace('/[^\w\s]/', ' ', $text);
    $words = preg_split('/\s+/', $text);
    
    // Remove common stopwords
    $stopwords = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by', 'is', 'are', 'was', 'were', 'be', 'been', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could', 'should'];
    $words = array_filter($words, function($word) use ($stopwords) {
        return !in_array($word, $stopwords) && strlen($word) > 2;
    });
    
    // Apply stemming and normalization
    $processedWords = [];
    foreach ($words as $word) {
        $stemmed = stemWord($word);
        if (strlen($stemmed) > 2) {
            $processedWords[] = $stemmed;
        }
    }
    
    return array_values($processedWords);
}

function stemWord($word) {
    // Remove common suffixes
    $suffixes = [
        'ing', 'ed', 'er', 'est', 'ly', 'tion', 'sion', 'ity', 'ness', 
        'ment', 'able', 'ible', 'al', 'ial', 'ic', 'ical', 'ous', 'ious',
        'ive', 'ative', 'itive', 's', 'es', 'ies', 'ism', 'ist', 'ize', 'ise'
    ];
    
    // Sort suffixes by length (longest first) to handle compound suffixes
    usort($suffixes, function($a, $b) {
        return strlen($b) - strlen($a);
    });
    
    $originalWord = $word;
    
    // Apply suffix removal
    foreach ($suffixes as $suffix) {
        if (strlen($word) > strlen($suffix) + 2 && substr($word, -strlen($suffix)) === $suffix) {
            $word = substr($word, 0, -strlen($suffix));
            break; // Only remove one suffix
        }
    }
    
    // Ensure the stemmed word is meaningful (at least 3 characters)
    return strlen($word) >= 3 ? $word : $originalWord;
}
?>

