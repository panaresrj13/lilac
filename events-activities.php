<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}
$user = $_SESSION['user'];
$token = $_SESSION['token'];

require_once __DIR__ . '/api/config.php';
$isAdmin = lilac_is_admin();

// Refresh user data from database to ensure profile picture is up to date
try {
    $pdo = getDatabaseConnection();
    if (!($pdo instanceof FileBasedDatabase)) {
        // Ensure profile_picture column exists
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
            if ($stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL DEFAULT NULL AFTER full_name");
            }
        } catch (Exception $e) {
            // Column might already exist, continue
        }
        
        // Get fresh user data from database
        $stmt = $pdo->prepare('SELECT id, username, email, full_name, role, department, phone, profile_picture, created_at FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($dbUser) {
            // Update session with fresh data from database
            $_SESSION['user'] = array_merge($user, $dbUser);
            $user = $_SESSION['user'];
        }
    }
} catch (Exception $e) {
    // If database refresh fails, continue with session data
    error_log('Failed to refresh user data from database: ' . $e->getMessage());
}

$events = [];
try {
    $pdo = getDatabaseConnection();
    if ($pdo instanceof FileBasedDatabase) {
        $dataDir = __DIR__ . '/data/events/';
        if (is_dir($dataDir)) {
            $files = glob($dataDir . '*.json');
            foreach ($files as $file) {
                $data = json_decode(file_get_contents($file), true);
                if ($data) $events[] = $data;
            }
        }
    } else {
        // Load all events for calendar display (both admin and users see all events)
        $stmt = $pdo->query('SELECT e.*, u.username as created_by, u.full_name FROM events e LEFT JOIN users u ON e.user_id = u.id ORDER BY e.event_date DESC');
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log('Events load error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"/>
<title>Events &amp; Activities · LILAC</title>
<?php include __DIR__ . '/includes/app-head.php'; ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="stylesheet" href="css/award-analyzer.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="js/award-analyzer.js"></script>
<style>
        /* Modern Flatpickr Calendar Styling */
        .flatpickr-calendar {
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(0, 0, 0, 0.1);
            font-family: 'Inter', sans-serif;
        }
        
        .dark .flatpickr-calendar {
            background: #1f2937;
            border-color: #374151;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
        }
        
        .flatpickr-months {
            border-radius: 12px 12px 0 0;
            padding: 12px;
            background: linear-gradient(135deg, #137fec 0%, #0d6efd 100%);
        }
        
        .dark .flatpickr-months {
            background: linear-gradient(135deg, #1e40af 0%, #1e3a8a 100%);
        }
        
        .flatpickr-month {
            color: white;
        }
        
        .flatpickr-current-month {
            font-weight: 600;
            font-size: 15px;
        }
        
        .flatpickr-prev-month,
        .flatpickr-next-month {
            color: white;
            fill: white;
            padding: 4px;
            border-radius: 6px;
            transition: background-color 0.2s;
        }
        
        .flatpickr-prev-month:hover,
        .flatpickr-next-month:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .flatpickr-weekdays {
            background: rgba(0, 0, 0, 0.05);
            padding: 8px 0;
        }
        
        .dark .flatpickr-weekdays {
            background: rgba(255, 255, 255, 0.05);
        }
        
        .flatpickr-weekday {
            color: #6b7280;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .dark .flatpickr-weekday {
            color: #9ca3af;
        }
        
        .flatpickr-day {
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s;
            margin: 2px;
        }
        
        .flatpickr-day:hover {
            background: #e5e7eb;
            border-color: #e5e7eb;
            transform: scale(1.05);
        }
        
        .dark .flatpickr-day { color: #e2e8f0; }
        .dark .flatpickr-day.prevMonthDay,
        .dark .flatpickr-day.nextMonthDay { color: #64748b; }
        .dark .flatpickr-months .flatpickr-month,
        .dark .flatpickr-current-month,
        .dark .flatpickr-current-month .flatpickr-monthDropdown-months,
        .dark .flatpickr-current-month input.cur-year,
        .dark .flatpickr-months .flatpickr-prev-month,
        .dark .flatpickr-months .flatpickr-next-month { color: #e2e8f0; fill: #e2e8f0; }
        .dark .flatpickr-day:hover {
            background: #374151;
            border-color: #4b5563;
        }
        
        .flatpickr-day.selected,
        .flatpickr-day.startRange,
        .flatpickr-day.endRange {
            background: #137fec;
            border-color: #137fec;
            color: white;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(19, 127, 236, 0.3);
        }
        
        .flatpickr-day.selected:hover,
        .flatpickr-day.startRange:hover,
        .flatpickr-day.endRange:hover {
            background: #0d6efd;
            transform: scale(1.05);
        }
        
        .flatpickr-day.today {
            border-color: #137fec;
            font-weight: 600;
        }
        
        .flatpickr-day.today:hover {
            background: #137fec;
            color: white;
        }
        
        .flatpickr-day.flatpickr-disabled {
            color: #d1d5db;
            cursor: not-allowed;
        }
        
        .dark .flatpickr-day.flatpickr-disabled {
            color: #4b5563;
        }
        
        .flatpickr-time {
            border-top: 1px solid rgba(0, 0, 0, 0.1);
            padding: 12px;
        }
        
        .dark .flatpickr-time {
            border-top-color: #374151;
        }
        
        .flatpickr-time input {
            border-radius: 6px;
            font-weight: 500;
        }
        
        .flatpickr-time input:hover {
            background: #f3f4f6;
        }
        
        .dark .flatpickr-time input:hover {
            background: #374151;
        }
        
        /* Input field styling */
        .flatpickr-input {
            padding-right: 40px !important;
        }
        
        .flatpickr-input:focus {
            border-color: #137fec;
            box-shadow: 0 0 0 3px rgba(19, 127, 236, 0.1);
        }

        /* Clickable table rows */
        tbody tr {
            cursor: pointer;
        }

        tbody tr:hover {
            background-color: rgba(19, 127, 236, 0.05) !important;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .dark tbody tr:hover {
            background-color: rgba(19, 127, 236, 0.1) !important;
        }

        /* Prevent hover effects on buttons and checkboxes */
        tbody tr:hover td button,
        tbody tr:hover td input[type="checkbox"] {
            pointer-events: auto;
        }

        /* Draggable modal styles */
        .dragging {
            user-select: none;
        }
        
        .dragging * {
            pointer-events: none;
        }
</style>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'Events & Activities';
$pageSubtitle = 'Plan and track internationalization events and schedules';
$pageIcon = 'event';
$pageIconBg = 'linear-gradient(135deg, #3b82f6, #06b6d4)';
include __DIR__ . '/includes/app-shell-start.php';
?>
<div class="p-6 lg:p-8">
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <div class="xl:col-span-2 space-y-6">
      <div id="upcomingEventsSection" class="bg-card-light dark:bg-card-dark p-6 rounded-xl shadow-sm border border-border-light dark:border-border-dark hidden">
        <div class="flex justify-between items-center mb-4">
          <div>
            <h3 class="text-xl font-bold text-text-light dark:text-text-dark">Upcoming Events</h3>
            <?php if (!$isAdmin): ?>
            <p class="text-sm text-text-muted-light dark:text-text-muted-dark">Don't miss out—get notified for your favorite upcoming events.</p>
            <?php endif; ?>
          </div>
        </div>
        <div id="upcomingEventsContainer" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <!-- Upcoming events will be injected here -->
        </div>
      </div>

      

      <div id="completedEventsSection" class="bg-card-light dark:bg-card-dark p-6 rounded-xl shadow-sm border border-border-light dark:border-border-dark hidden">
        <div class="flex justify-between items-center mb-4">
          <div>
            <h3 class="text-xl font-bold text-text-light dark:text-text-dark">Completed Events</h3>
            <p class="text-sm text-text-muted-light dark:text-text-muted-dark">Recent events that have already taken place.</p>
          </div>
          
      </div>
        <div id="completedEventsContainer" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <!-- Completed events will be injected here -->
        </div>
  </div>

      <!-- Events Table View -->
      <div class="bg-card-light dark:bg-card-dark p-6 rounded-xl shadow-sm border border-border-light dark:border-border-dark">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
          <div>
            <h3 class="text-xl font-bold text-text-light dark:text-text-dark">All Events</h3>
            <p class="text-sm text-text-muted-light dark:text-text-muted-dark">View all events in a table format</p>
          </div>
          
          <!-- Filter, Sort, and Add Event Buttons -->
          <div class="flex items-center gap-2">
            <div class="relative">
              <button id="eventFilterBtn" class="flex items-center gap-2 px-4 py-2 text-sm font-medium text-text-light bg-card-light border border-border-light rounded-lg hover:bg-gray-50 dark:bg-background-dark/50 dark:text-text-muted-dark dark:border-border-dark dark:hover:bg-card-dark">
                <span class="material-symbols-outlined text-base">filter_list</span>
                <span id="eventFilterText">Filter</span>
              </button>
              
              <!-- Filter Dropdown Menu -->
              <div id="eventFilterDropdown" class="absolute right-0 mt-2 w-80 bg-white dark:bg-background-dark rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 z-50 hidden max-h-96 overflow-y-auto">
                <div class="py-2">
                  <!-- Status Filter -->
                  <div class="px-4 py-2 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Filter by Status</div>
                  
                  <button class="event-filter-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-filter="status" data-value="all">
                    <span>All Status</span>
                    <span class="event-filter-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-filter-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-filter="status" data-value="upcoming">
                    <span>Upcoming</span>
                    <span class="event-filter-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-filter-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-filter="status" data-value="today">
                    <span>Today</span>
                    <span class="event-filter-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-filter-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-filter="status" data-value="completed">
                    <span>Completed</span>
                    <span class="event-filter-indicator hidden">✓</span>
                  </button>
                  
                  <div class="border-t border-gray-200 dark:border-gray-700 my-1"></div>
                  
                  <!-- Location Filter -->
                  <div class="px-4 py-2 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Filter by Location</div>
                  
                  <div class="px-4 py-2">
                    <label class="sr-only" for="eventLocationFilter">Search location</label>
                    <input type="text" id="eventLocationFilter" placeholder="Search location..." class="w-full px-3 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-background-dark text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary">
                  </div>
                  
                  <div class="border-t border-gray-200 dark:border-gray-700 my-1"></div>
                  
                  <!-- Date Range Filters -->
                  <div class="px-4 py-2 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Filter by Date Range</div>
                  
                  <div class="px-4 py-2 space-y-2">
                    <div>
                      <label class="block text-xs text-gray-600 dark:text-gray-400 mb-1" for="eventDateFromFilter">Event Date From</label>
                      <div class="relative">
                        <input type="text" id="eventDateFromFilter" class="w-full px-2 py-1 text-xs border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-background-dark text-gray-900 dark:text-white focus:outline-none focus:ring-1 focus:ring-primary cursor-pointer" placeholder="Select start date" readonly/>
                        <span class="material-symbols-outlined absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-500 pointer-events-none text-xs">calendar_today</span>
                      </div>
                    </div>
                    <div>
                      <label class="block text-xs text-gray-600 dark:text-gray-400 mb-1" for="eventDateToFilter">Event Date To</label>
                      <div class="relative">
                        <input type="text" id="eventDateToFilter" class="w-full px-2 py-1 text-xs border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-background-dark text-gray-900 dark:text-white focus:outline-none focus:ring-1 focus:ring-primary cursor-pointer" placeholder="Select end date" readonly/>
                        <span class="material-symbols-outlined absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-500 pointer-events-none text-xs">calendar_today</span>
                      </div>
                    </div>
                  </div>
                  
                  <div class="border-t border-gray-200 dark:border-gray-700 my-1"></div>
                  
                  <button id="eventClearFilter" class="w-full text-left px-4 py-2 text-sm text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800">
                    Clear All Filters
                  </button>
                </div>
              </div>
            </div>
            
            <div class="relative">
              <button id="eventSortBtn" class="flex items-center gap-2 px-4 py-2 text-sm font-medium text-text-light bg-card-light border border-border-light rounded-lg hover:bg-gray-50 dark:bg-background-dark/50 dark:text-text-muted-dark dark:border-border-dark dark:hover:bg-card-dark">
                <span class="material-symbols-outlined text-base">swap_vert</span>
                <span id="eventSortText">Sort</span>
              </button>
              
              <!-- Sort Dropdown Menu -->
              <div id="eventSortDropdown" class="absolute right-0 mt-2 w-56 bg-white dark:bg-background-dark rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 z-50 hidden">
                <div class="py-2">
                  <div class="px-4 py-2 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Sort by</div>
                  
                  <button class="event-sort-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-sort="title" data-direction="asc">
                    <span>Event Name (A-Z)</span>
                    <span class="event-sort-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-sort-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-sort="title" data-direction="desc">
                    <span>Event Name (Z-A)</span>
                    <span class="event-sort-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-sort-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-sort="date" data-direction="desc">
                    <span>Date (Newest)</span>
                    <span class="event-sort-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-sort-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-sort="date" data-direction="asc">
                    <span>Date (Oldest)</span>
                    <span class="event-sort-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-sort-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-sort="location" data-direction="asc">
                    <span>Location (A-Z)</span>
                    <span class="event-sort-indicator hidden">✓</span>
                  </button>
                  
                  <button class="event-sort-option w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 flex items-center justify-between" data-sort="status" data-direction="asc">
                    <span>Status (A-Z)</span>
                    <span class="event-sort-indicator hidden">✓</span>
                  </button>
                  
                  <div class="border-t border-gray-200 dark:border-gray-700 my-1"></div>
                  
                  <button id="eventClearSort" class="w-full text-left px-4 py-2 text-sm text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800">
                    Clear Sort
                  </button>
                </div>
              </div>
            </div>
            
            <!-- Add Event button - moved beside Sort -->
            <button type="button" id="addEventBtn" class="flex items-center gap-2 whitespace-nowrap px-4 py-2 text-sm font-semibold text-white bg-violet-600 hover:bg-violet-700 rounded-lg transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2">
              <span class="material-symbols-outlined">add</span>
              <span>Add Event</span>
            </button>
          </div>
        </div>
        
        <div class="rounded-xl overflow-hidden border border-border-light dark:border-border-dark">
          <div class="overflow-x-auto">
            <table class="w-full divide-y divide-border-light dark:divide-border-dark">
              <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                  <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-text-muted-light dark:text-text-muted-dark uppercase tracking-wider">Event Name</th>
                  <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-text-muted-light dark:text-text-muted-dark uppercase tracking-wider">Date</th>
                  <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-text-muted-light dark:text-text-muted-dark uppercase tracking-wider">Time</th>
                  <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-text-muted-light dark:text-text-muted-dark uppercase tracking-wider">Location</th>
                  <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-text-muted-light dark:text-text-muted-dark uppercase tracking-wider">Status</th>
                  <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-text-muted-light dark:text-text-muted-dark uppercase tracking-wider">Actions</th>
                </tr>
              </thead>
              <tbody id="eventsTableBody" class="divide-y divide-border-light dark:divide-border-dark">
                <!-- Table rows will be populated dynamically -->
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </div>

    <div class="space-y-6">
      <div class="bg-card-light dark:bg-card-dark p-4 rounded-xl shadow-sm border border-border-light dark:border-border-dark">
        <div class="flex justify-between items-center mb-4">
          <div class="relative">
            <button id="calendarTitle" type="button" class="flex items-center gap-1 px-3 py-1.5 rounded-lg border border-border-light dark:border-border-dark bg-background-light dark:bg-background-dark hover:bg-gray-50 dark:hover:bg-card-dark transition-colors font-semibold text-text-light dark:text-text-dark cursor-pointer">
              <span id="calendarTitleText">Loading...</span>
              <span class="material-symbols-outlined text-sm">expand_more</span>
            </button>
            <div id="monthYearDropdown" class="hidden absolute left-0 top-full mt-2 w-48 bg-white dark:bg-card-dark rounded-lg shadow-xl border border-border-light dark:border-border-dark z-50 max-h-80 overflow-y-auto">
              <!-- Month/Year options will be generated here -->
            </div>
          </div>
          <div class="flex items-center gap-1">
            <button id="prevMonth" class="p-1 rounded-full hover:bg-gray-100 dark:hover:bg-background-dark transition-colors" title="Previous">
              <span class="material-symbols-outlined text-lg">keyboard_arrow_up</span>
            </button>
            <button id="nextMonth" class="p-1 rounded-full hover:bg-gray-100 dark:hover:bg-background-dark transition-colors" title="Next">
              <span class="material-symbols-outlined text-lg">keyboard_arrow_down</span>
            </button>
          </div>
        </div>
        <div class="grid grid-cols-7 text-center text-xs text-text-muted-light dark:text-text-muted-dark" id="calendarGrid">
          <div class="py-2">S</div>
          <div class="py-2">M</div>
          <div class="py-2">T</div>
          <div class="py-2">W</div>
          <div class="py-2">T</div>
          <div class="py-2">F</div>
          <div class="py-2">S</div>
          <!-- Calendar days will be generated dynamically -->
        </div>
        <script>
          // Immediate update of calendar title and render calendar - runs as soon as this element is parsed
          (function() {
            function updateTitleAndRenderCalendar() {
              const titleEl = document.getElementById('calendarTitleText');
              if (titleEl && titleEl.textContent === 'Loading...') {
                const now = new Date();
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                titleEl.textContent = months[now.getMonth()] + ' ' + now.getFullYear();
              }
              
              // Also try to render calendar immediately if functions are available
              if (typeof window.renderCalendar === 'function' && typeof window.currentDate !== 'undefined') {
                try {
                  window.renderCalendar();
                } catch (e) {
                  console.error('❌ Error rendering calendar from inline script:', e);
                }
              }
            }
            
            // Try immediately
            if (document.readyState === 'loading') {
              document.addEventListener('DOMContentLoaded', function() {
                setTimeout(updateTitleAndRenderCalendar, 200);
              });
            } else {
              setTimeout(updateTitleAndRenderCalendar, 200);
            }
            
            // Also try after delays to catch when functions are defined
            setTimeout(updateTitleAndRenderCalendar, 500);
            setTimeout(updateTitleAndRenderCalendar, 1000);
          })();
        </script>
        <div class="mt-3 pt-3 border-t border-border-light dark:border-border-dark">
          <div class="flex items-center justify-center gap-4 text-xs text-text-muted-light dark:text-text-muted-dark">
            <div class="flex items-center gap-1">
              <div class="w-1 h-1 bg-primary rounded-full"></div>
              <span id="scheduledEventsTitle">Scheduled Events</span>
            </div>
          </div>
        </div>
      </div>
      <div class="bg-card-light dark:bg-card-dark p-4 rounded-xl shadow-sm border border-border-light dark:border-border-dark">
        <div id="todayEventsContainer" class="space-y-4">
          <!-- Today's events will be dynamically loaded here -->
        </div>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/includes/app-shell-end.php'; ?>
<!-- Add Event Modal -->
<div id="addEventModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center z-[9999] p-4">
  <div id="addEventModalCard" class="bg-card-light dark:bg-card-dark rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto border border-border-light dark:border-border-dark relative">
    <!-- Modal Header with close icon -->
    <div id="addEventModalHeader" class="flex justify-end items-center p-3 border-b border-border-light dark:border-border-dark">
      <button id="closeAddEvent" class="p-2 hover:bg-gray-100 dark:hover:bg-white/10 rounded-full transition-colors" data-no-drag>
        <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark">close</span>
      </button>
    </div>
    <div class="p-3">
      <div class="flex items-center gap-2 mb-2">
        <input id="evTitle" type="text" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" class="flex-1 text-xl font-medium bg-transparent border-0 border-b border-border-light dark:border-border-dark focus:border-primary focus:ring-0 focus:outline-none pb-1.5 placeholder:text-text-muted-light dark:placeholder:text-text-muted-dark" placeholder="Add title" />
        <button type="button" id="evAddImageIcon" class="p-2 text-text-muted-light dark:text-text-muted-dark hover:text-primary hover:bg-primary/10 rounded-full transition-colors" title="Add Image">
          <span class="material-symbols-outlined">image</span>
        </button>
      </div>
      <div class="space-y-3">
        <div class="flex items-start gap-3">
          <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark mt-1">schedule</span>
          <div class="flex-1">
            <div class="flex items-center gap-2 flex-wrap relative" id="timeRangeContainer">
              <div class="relative">
                <input id="evDate" type="text" autocomplete="off" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-full text-sm font-medium text-text-light dark:text-text-dark dark:bg-white/10 border-0 outline-none focus:outline-none ring-0 focus:ring-0 cursor-pointer pr-10" placeholder="Select event date" readonly />
                <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-text-muted-light dark:text-text-muted-dark pointer-events-none text-sm">calendar_today</span>
              </div>
              <button id="evTimeRangeBtn" type="button" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-full text-sm font-medium text-text-light dark:text-text-dark dark:bg-white/10 border-0 outline-none">
                <span id="evTimeRangeText">--:-- -- - --:-- --</span>
              </button>
              <!-- Time range popover -->
              <div id="timeRangePopover" class="hidden absolute z-50 top-12 left-0 bg-white dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-xl w-72 max-h-80 overflow-y-auto">
                <div class="p-2 border-b border-border-light dark:border-border-dark flex items-center gap-2">
                  <button id="timeTabStart" class="px-3 py-1.5 rounded-lg text-sm font-medium bg-primary/10 text-primary">Start</button>
                  <button id="timeTabEnd" class="px-3 py-1.5 rounded-lg text-sm font-medium">End</button>
                </div>
                <div id="timeOptions" class="p-2 space-y-1"></div>
              </div>
            </div>
            
          </div>
        </div>
        
        <div class="flex items-center gap-3">
          <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark">place</span>
          <div class="flex-1">
            <input id="evLocation" type="text" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" class="w-full bg-transparent border-0 border-b border-transparent outline-none focus:outline-none ring-0 focus:ring-0 focus:border-border-light dark:focus:border-border-dark shadow-none focus:shadow-none text-sm transition-colors" placeholder="Add location (e.g., Iloilo)" style="box-shadow: none !important;" />
            <div id="locationSuggestions" class="hidden mt-2 rounded-lg border border-border-light dark:border-border-dark bg-white dark:bg-card-dark shadow-lg max-h-48 overflow-y-auto">
              <div id="suggestionsList" class="p-2 space-y-1">
                <!-- Location suggestions will appear here -->
              </div>
            </div>
          </div>
        </div>
        <div class="flex items-center gap-3">
          <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark">description</span>
          <input id="evDesc" type="text" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" class="flex-1 bg-transparent border-0 border-b border-transparent outline-none focus:outline-none ring-0 focus:ring-0 focus:border-border-light dark:focus:border-border-dark shadow-none focus:shadow-none text-sm transition-colors" placeholder="Add description or a Google Drive attachment" style="box-shadow: none !important;" />
        </div>
        <div class="flex items-center gap-3">
          <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark">attach_file</span>
          <div class="flex-1">
            <button type="button" id="evAttachDocumentBtn" class="text-sm text-primary hover:text-primary/80 flex items-center gap-2">
              <span class="material-symbols-outlined text-sm">add</span>
              <span id="evAttachDocumentText">Add Supporting Document</span>
            </button>
            <input type="file" id="evDocumentFileInput" accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png" class="hidden" />
            <input type="hidden" id="evDocumentId" />
            <!-- Separate Image Upload -->
            <input type="file" id="evImageFileInput" accept="image/*" class="hidden" />
            <input type="hidden" id="evImagePath" />
            <div id="evAttachedDocument" class="hidden mt-2 p-2 bg-gray-50 dark:bg-slate-800 rounded text-sm">
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <span id="evAttachedDocumentName" class="text-text-light dark:text-text-dark"></span>
                  <span id="evAnalyzingStatus" class="hidden text-xs text-primary flex items-center gap-1">
                    <span class="material-symbols-outlined text-xs animate-spin">hourglass_empty</span>
                    Analyzing...
                  </span>
                </div>
                <button type="button" id="evRemoveDocument" class="text-red-500 hover:text-red-700">
                  <span class="material-symbols-outlined text-sm">close</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="flex items-center justify-end mt-3">
        <button type="button" id="saveAddEvent" class="bg-violet-600 hover:bg-violet-700 text-white px-6 py-2 rounded-lg text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2">Save</button>
      </div>
    </div>
  </div>
  
</div>

<!-- Reminder Selection Modal -->
<div id="reminderModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center z-[9999] p-4 overflow-y-auto">
  <div class="bg-card-light dark:bg-card-dark rounded-xl shadow-lg w-full max-w-md max-h-[90vh] overflow-y-auto border border-border-light dark:border-border-dark relative p-6">
    <button id="closeReminderModal" class="absolute top-3 right-3 rounded-full p-1.5 hover:bg-gray-100 dark:hover:bg-white/10">
      <span class="material-symbols-outlined">close</span>
    </button>
    <div class="flex justify-between items-start mb-4">
      <div>
        <h3 class="text-2xl font-bold text-text-light dark:text-text-dark">Set Reminder</h3>
        <p class="text-text-muted-light dark:text-text-muted-dark text-sm">Choose when to be reminded.</p>
      </div>
    </div>
    <div class="bg-background-light dark:bg-background-dark p-4 rounded-lg mb-6">
      <p class="font-semibold text-text-light dark:text-text-dark" id="reminderEventTitle"></p>
      <p class="text-sm text-text-muted-light dark:text-text-muted-dark" id="reminderEventDateTime"></p>
    </div>

    <div class="space-y-4">
      <p class="text-sm font-medium text-text-muted-light dark:text-text-muted-dark">QUICK REMINDERS</p>
      <div class="grid grid-cols-3 gap-2">
        <button type="button" class="flex flex-col items-center justify-center p-3 border border-border-light dark:border-border-dark rounded-lg hover:bg-blue-50 dark:hover:bg-blue-900/30 hover:border-primary transition-colors text-center group" onclick="document.querySelector('input[name=reminderTime][value=custom]').checked=true; document.getElementById('customDays').value=0; document.getElementById('customTime').value='00:10';">
          <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark group-hover:text-primary">schedule</span>
          <span class="text-sm font-medium text-text-light dark:text-text-dark mt-1">10 min before</span>
        </button>
        <button type="button" class="flex flex-col items-center justify-center p-3 border border-border-light dark:border-border-dark rounded-lg hover:bg-blue-50 dark:hover:bg-blue-900/30 hover:border-primary transition-colors text-center group" onclick="document.querySelector('input[name=reminderTime][value=1hour]').checked=true;">
          <span class="material-symbols-outlined text-primary">schedule</span>
          <span class="text-sm font-medium text-primary mt-1">1 hour before</span>
        </button>
        <button type="button" class="flex flex-col items-center justify-center p-3 border border-border-light dark:border-border-dark rounded-lg hover:bg-blue-50 dark:hover:bg-blue-900/30 hover:border-primary transition-colors text-center group" onclick="document.querySelector('input[name=reminderTime][value=1day]').checked=true;">
          <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark group-hover:text-primary">event</span>
          <span class="text-sm font-medium text-text-light dark:text-text-dark mt-1">1 day before</span>
        </button>
      </div>

      <div>
        <p class="text-sm font-medium text-text-muted-light dark:text-text-muted-dark mt-6 mb-2">CUSTOM REMINDER</p>
        <div class="grid grid-cols-2 gap-4">
          <button type="button" class="flex items-center justify-between w-full p-3 border border-border-light dark:border-border-dark bg-background-light dark:bg-background-dark rounded-lg hover:border-primary transition-colors group" onclick="document.querySelector('input[name=reminderTime][value=custom]').checked=true; document.getElementById('customDate').showPicker && document.getElementById('customDate').showPicker();">
            <div class="flex items-center">
              <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark group-hover:text-primary mr-3">calendar_today</span>
              <div>
                <p class="text-xs font-medium text-text-muted-light dark:text-text-muted-dark">Date</p>
                <p class="text-sm font-semibold text-text-light dark:text-text-dark" id="customDatePreview">—</p>
              </div>
            </div>
            <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark">arrow_drop_down</span>
          </button>
          <button type="button" class="flex items-center justify-between w-full p-3 border border-border-light dark:border-border-dark bg-background-light dark:bg-background-dark rounded-lg hover:border-primary transition-colors group" onclick="document.querySelector('input[name=reminderTime][value=custom]').checked=true; document.getElementById('customTime').showPicker && document.getElementById('customTime').showPicker();">
            <div class="flex items-center">
              <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark group-hover:text-primary mr-3">schedule</span>
              <div>
                <p class="text-xs font-medium text-text-muted-light dark:text-text-muted-dark">Time</p>
                <p class="text-sm font-semibold text-text-light dark:text-text-dark" id="customTimePreview">—</p>
              </div>
            </div>
            <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark">arrow_drop_down</span>
          </button>
        </div>
      </div>

      <!-- Hidden actual controls to keep existing logic working -->
      <div class="sr-only">
        <label><input type="radio" name="reminderTime" value="1hour">1 hour</label>
        <label><input type="radio" name="reminderTime" value="1day">1 day</label>
        <label><input type="radio" name="reminderTime" value="1week">1 week</label>
        <label><input type="radio" name="reminderTime" value="custom">custom</label>
        <input type="text" id="customDate" readonly>
        <input type="time" id="customTime">
        <input type="number" id="customDays">
      </div>
    </div>

    <div class="flex justify-end space-x-3 mt-6">
      <button id="cancelReminder" class="px-4 py-2 rounded-lg text-sm font-semibold text-text-muted-light dark:text-text-muted-dark hover:bg-background-light dark:hover:bg-background-dark transition-colors">Cancel</button>
      <button type="button" id="setReminder" class="px-4 py-2 rounded-lg text-sm font-semibold bg-violet-600 hover:bg-violet-700 text-white transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2">Set Reminder</button>
    </div>
  </div>
</div>

<script>
        // User role from PHP
        const isAdmin = <?php echo $isAdmin ? 'true' : 'false'; ?>;
        const currentUserId = <?php echo (int) $_SESSION['user_id']; ?>;
        // Old builds kept a browser copy of events / navbar notifications; the server is the only source now.
        try { ['upcomingEvents', 'appNotifications', 'enableServerAPI'].forEach(k => localStorage.removeItem(k)); } catch (_) {}
        // URL for src/href built from server data: only relative, http(s) or data:image URLs; returned HTML-escaped.
        function safeUrl(url) {
            const u = String(url == null ? '' : url).trim();
            if (!u) return '';
            if (/^(https?:)?\/\//i.test(u) || /^data:image\//i.test(u) || !/^[a-z][a-z0-9+.-]*:/i.test(u)) return escapeHtml(u);
            return '';
        }

        document.addEventListener('DOMContentLoaded', () => {
            // Initialize Flatpickr date pickers
            let eventDateFromFilterPicker = null;
            let eventDateToFilterPicker = null;
            let evDatePicker = null;
            let customDatePicker = null;
            
            function initDatePickers() {
                // Filter date pickers
                const eventDateFromFilter = document.getElementById('eventDateFromFilter');
                const eventDateToFilter = document.getElementById('eventDateToFilter');
                const evDate = document.getElementById('evDate');
                const customDate = document.getElementById('customDate');
                
                if (eventDateFromFilter && typeof flatpickr !== 'undefined') {
                    if (eventDateFromFilterPicker) eventDateFromFilterPicker.destroy();
                    eventDateFromFilterPicker = flatpickr(eventDateFromFilter, {
                        dateFormat: 'Y-m-d',
                        altInput: true,
                        altFormat: 'F j, Y',
                        theme: 'dark' === document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                        allowInput: false,
                        clickOpens: true,
                        animate: true,
                        monthSelectorType: 'static',
                        prevArrow: '<span class="material-symbols-outlined">chevron_left</span>',
                        nextArrow: '<span class="material-symbols-outlined">chevron_right</span>',
                        locale: { firstDayOfWeek: 0 }
                    });
                }
                
                if (eventDateToFilter && typeof flatpickr !== 'undefined') {
                    if (eventDateToFilterPicker) eventDateToFilterPicker.destroy();
                    eventDateToFilterPicker = flatpickr(eventDateToFilter, {
                        dateFormat: 'Y-m-d',
                        altInput: true,
                        altFormat: 'F j, Y',
                        theme: 'dark' === document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                        allowInput: false,
                        clickOpens: true,
                        animate: true,
                        monthSelectorType: 'static',
                        prevArrow: '<span class="material-symbols-outlined">chevron_left</span>',
                        nextArrow: '<span class="material-symbols-outlined">chevron_right</span>',
                        locale: { firstDayOfWeek: 0 }
                    });
                }
                
                if (evDate && typeof flatpickr !== 'undefined') {
                    if (evDatePicker) evDatePicker.destroy();
                    evDatePicker = flatpickr(evDate, {
                        dateFormat: 'Y-m-d',
                        altInput: true,
                        altFormat: 'F j, Y',
                        theme: 'dark' === document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                        allowInput: false,
                        clickOpens: true,
                        animate: true,
                        monthSelectorType: 'static',
                        prevArrow: '<span class="material-symbols-outlined">chevron_left</span>',
                        nextArrow: '<span class="material-symbols-outlined">chevron_right</span>',
                        locale: { firstDayOfWeek: 0 }
                    });
                }
                
                if (customDate && typeof flatpickr !== 'undefined') {
                    if (customDatePicker) customDatePicker.destroy();
                    customDatePicker = flatpickr(customDate, {
                        dateFormat: 'Y-m-d',
                        altInput: true,
                        altFormat: 'F j, Y',
                        theme: 'dark' === document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                        allowInput: false,
                        clickOpens: true,
                        animate: true,
                        monthSelectorType: 'static',
                        prevArrow: '<span class="material-symbols-outlined">chevron_left</span>',
                        nextArrow: '<span class="material-symbols-outlined">chevron_right</span>',
                        locale: { firstDayOfWeek: 0 },
                        onChange: function(selectedDates, dateStr, instance) {
                            const preview = document.getElementById('customDatePreview');
                            if (preview && dateStr) {
                                const date = new Date(dateStr);
                                preview.textContent = date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                            }
                        }
                    });
                }
            }
            
            // Initialize date pickers after DOM is ready
            setTimeout(() => {
                initDatePickers();
            }, 100);
            
            // Theme changes come from the shared shell: re-create the date pickers so they pick up the new theme
            window.addEventListener('lilac:themechange', () => {
                setTimeout(() => { initDatePickers(); }, 50);
            });

            // Add Event modal handlers (restored)
            const addEventBtn = document.getElementById('addEventBtn');
            const addEventModal = document.getElementById('addEventModal');
            const closeAddEvent = document.getElementById('closeAddEvent');
            const cancelAddEvent = document.getElementById('cancelAddEvent');
            const saveAddEvent = document.getElementById('saveAddEvent');

            const openModal = () => {
                if (addEventModal) { 
                    addEventModal.classList.remove('hidden'); 
                    addEventModal.classList.add('flex'); 
                    
                    // Reset to Create Mode
                    addEventModal.dataset.mode = 'create';
                    delete addEventModal.dataset.eventId;
                    const saveBtn = document.getElementById('saveAddEvent');
                    if (saveBtn) saveBtn.textContent = 'Save';
                    
                    // Clear form
                    if(document.getElementById('evTitle')) document.getElementById('evTitle').value = '';
                    if(evDatePicker) {
                        evDatePicker.clear();
                    } else if(document.getElementById('evDate')) {
                        document.getElementById('evDate').value = '';
                    }
                    if(document.getElementById('evLocation')) document.getElementById('evLocation').value = '';
                    if(document.getElementById('evDesc')) document.getElementById('evDesc').value = '';
                    if(document.getElementById('evTimeRangeText')) document.getElementById('evTimeRangeText').textContent = '--:-- -- - --:-- --';
                    
                    // Reset Image
                    if(document.getElementById('evImagePath')) document.getElementById('evImagePath').value = '';
                    const imgIcon = document.getElementById('evAddImageIcon');
                    if(imgIcon) {
                         imgIcon.classList.remove('text-green-500');
                         const sp = imgIcon.querySelector('span');
                         if(sp) { sp.textContent = 'image'; sp.classList.remove('animate-spin'); }
                    }
                    
                    // Reset Doc
                    if(document.getElementById('evDocumentId')) document.getElementById('evDocumentId').value = '';
                    if(document.getElementById('evAttachedDocument')) document.getElementById('evAttachedDocument').classList.add('hidden');
                    if(document.getElementById('evAttachDocumentText')) document.getElementById('evAttachDocumentText').textContent = 'Add Supporting Document';
                    const attachBtn = document.getElementById('evAttachDocumentBtn');
                    if(attachBtn) attachBtn.disabled = false;
                }
            };

            // Open Edit Event Modal
            window.openEditEventModal = async (eventId) => {
                try {
                    const response = await fetch(`api/events.php?id=${eventId}`);
                    const result = await response.json();
                    
                    if (!result.success || !result.event) {
                        throw new Error(result.error || 'Failed to fetch event details');
                    }
                    
                    const event = result.event;
                    const addEventModal = document.getElementById('addEventModal');
                    
                    if (addEventModal) {
                        // Set Mode
                        addEventModal.dataset.mode = 'edit';
                        addEventModal.dataset.eventId = eventId;
                        
                        const saveBtn = document.getElementById('saveAddEvent');
                        if (saveBtn) saveBtn.textContent = 'Update Event';
                        
                        // Populate Fields
                        document.getElementById('evTitle').value = event.title || '';
                        if(evDatePicker && (event.event_date || event.date)) {
                            evDatePicker.setDate(event.event_date || event.date, false);
                        } else if(document.getElementById('evDate')) {
                            document.getElementById('evDate').value = event.event_date || event.date || '';
                        }
                        document.getElementById('evLocation').value = event.location || '';
                        document.getElementById('evDesc').value = event.description || '';
                        
                        // Time Range
                        if (event.start_time && event.end_time) {
                            const formatTime = (t) => {
                                const [h, m] = t.split(':');
                                let hours = parseInt(h);
                                const ampm = hours >= 12 ? 'PM' : 'AM';
                                hours = hours % 12;
                                hours = hours ? hours : 12;
                                return `${hours}:${m} ${ampm}`;
                            };
                            document.getElementById('evTimeRangeText').textContent = `${formatTime(event.start_time)} - ${formatTime(event.end_time)}`;
                        } else {
                            document.getElementById('evTimeRangeText').textContent = '--:-- -- - --:-- --';
                        }
                        
                        // Image
                        const evImagePath = document.getElementById('evImagePath');
                        if (evImagePath) evImagePath.value = event.image_path || '';
                        const evAddImageIcon = document.getElementById('evAddImageIcon');
                        if (evAddImageIcon) {
                            const span = evAddImageIcon.querySelector('span');
                            if (event.image_path) {
                                if (span) span.textContent = 'check_circle';
                                evAddImageIcon.classList.add('text-green-500');
                            } else {
                                if (span) span.textContent = 'image';
                                evAddImageIcon.classList.remove('text-green-500');
                            }
                        }

                        // Document
                        const evDocumentId = document.getElementById('evDocumentId');
                        const evAttachedDocument = document.getElementById('evAttachedDocument');
                        const evAttachedDocumentName = document.getElementById('evAttachedDocumentName');
                        const evAttachDocumentText = document.getElementById('evAttachDocumentText');
                        const evAttachDocumentBtn = document.getElementById('evAttachDocumentBtn');
                        
                        if (evDocumentId) evDocumentId.value = event.document_id || '';
                        if (event.document_id) {
                            evAttachedDocument.classList.remove('hidden');
                            evAttachedDocumentName.textContent = event.document_title || 'Attached Document';
                            evAttachDocumentText.textContent = 'Change Document';
                            if(evAttachDocumentBtn) evAttachDocumentBtn.disabled = false;
                        } else {
                            evAttachedDocument.classList.add('hidden');
                            evAttachDocumentText.textContent = 'Add Supporting Document';
                            if(evAttachDocumentBtn) evAttachDocumentBtn.disabled = false;
                        }

                        // Show Modal
                        addEventModal.classList.remove('hidden');
                        addEventModal.classList.add('flex');
                    }
                } catch (error) {
                    console.error('Edit error:', error);
                    showToast('Error loading event: ' + error.message, 'error');
                }
            };
            let closeModal = () => {
                if (addEventModal) { addEventModal.classList.add('hidden'); addEventModal.classList.remove('flex'); }
            };
            addEventBtn && addEventBtn.addEventListener('click', openModal);
            closeAddEvent && closeAddEvent.addEventListener('click', closeModal);
            cancelAddEvent && cancelAddEvent.addEventListener('click', closeModal);

            // Document attachment handler
            const evAttachDocumentBtn = document.getElementById('evAttachDocumentBtn');
            const evDocumentFileInput = document.getElementById('evDocumentFileInput');
            const evDocumentId = document.getElementById('evDocumentId');
            const evAttachedDocument = document.getElementById('evAttachedDocument');
            const evAttachedDocumentName = document.getElementById('evAttachedDocumentName');
            const evRemoveDocument = document.getElementById('evRemoveDocument');
            const evAttachDocumentText = document.getElementById('evAttachDocumentText');

            // Trigger file picker when button is clicked
            if (evAttachDocumentBtn && evDocumentFileInput) {
                evAttachDocumentBtn.addEventListener('click', () => {
                    evDocumentFileInput.click();
                });
            }

            // Trigger file picker from image icon
            const evAddImageIcon = document.getElementById('evAddImageIcon');
            const evImageFileInput = document.getElementById('evImageFileInput');
            const evImagePath = document.getElementById('evImagePath');

            if (evAddImageIcon && evImageFileInput) {
                evAddImageIcon.addEventListener('click', () => {
                    evImageFileInput.click();
                });
            }

            // Handle Image Upload
            if (evImageFileInput) {
                evImageFileInput.addEventListener('change', async (e) => {
                    const file = e.target.files[0];
                    if (!file) return;

                    // Visual feedback
                    const iconSpan = evAddImageIcon.querySelector('span');
                    const originalIcon = 'image'; // default
                    
                    iconSpan.textContent = 'hourglass_empty';
                    iconSpan.classList.add('animate-spin');

                    const formData = new FormData();
                    formData.append('image', file);

                    try {
                        const response = await fetch('api/upload-event-image.php', {
                            method: 'POST',
                            body: formData
                        });
                        const result = await response.json();
                        
                        if (result.success) {
                            evImagePath.value = result.image_path;
                            // Success state
                            iconSpan.textContent = 'check_circle';
                            iconSpan.classList.remove('animate-spin');
                            evAddImageIcon.classList.add('text-green-500');
                            evAddImageIcon.classList.remove('text-text-muted-light', 'dark:text-text-muted-dark');
                        } else {
                            throw new Error(result.error || 'Upload failed');
                        }
                    } catch (error) {
                        console.error('Image upload error:', error);
                        showToast('Failed to upload image: ' + error.message, 'error');
                        iconSpan.textContent = originalIcon;
                        iconSpan.classList.remove('animate-spin');
                    }
                });
            }

            // Auto-open date picker on click
            const evDateInput = document.getElementById('evDate');
            if (evDateInput) {
                evDateInput.addEventListener('click', function() {
                    if (typeof this.showPicker === 'function') {
                        this.showPicker();
                    }
                });
            }

            // Handle file selection and upload
            if (evDocumentFileInput) {
                evDocumentFileInput.addEventListener('change', async (e) => {
                    const file = e.target.files[0];
                    if (!file) return;

                    // Validate file size (max 10MB)
                    const maxSize = 10 * 1024 * 1024;
                    if (file.size > maxSize) {
                        showToast('File size exceeds 10MB limit', 'error');
                        evDocumentFileInput.value = '';
                        return;
                    }

                    // Show uploading state
                    evAttachedDocumentName.textContent = 'Uploading...';
                    evAttachedDocument.classList.remove('hidden');
                    evAttachDocumentText.textContent = 'Change Document';
                    evAttachDocumentBtn.disabled = true;

                    try {
                        const formData = new FormData();
                        formData.append('file', file);
                        formData.append('title', file.name.replace(/\.[^/.]+$/, ''));
                        formData.append('description', '');
                        formData.append('category', 'Other Documents');
                        formData.append('source_page', 'events');

                        const uploadResponse = await fetch('api/other-documents.php', {
                            method: 'POST',
                            body: formData
                        });

                        if (!uploadResponse.ok) {
                            const text = await uploadResponse.text();
                            throw new Error(`Upload failed: ${text}`);
                        }

                        const uploadResult = await uploadResponse.json();

                        if (!uploadResult.success) {
                            throw new Error(uploadResult.error || 'Upload failed');
                        }

                        // Attach the uploaded document to the event
                        const docId = uploadResult.data.id;
                        const docName = uploadResult.data.title || uploadResult.data.file_name;
                        const docPath = uploadResult.data.file_path;

                        evDocumentId.value = docId;
                        evAttachedDocumentName.textContent = docName;
                        evAttachedDocument.classList.remove('hidden');
                        evAttachDocumentText.textContent = 'Change Document';
                        evAttachDocumentBtn.disabled = false;
                    } catch (error) {
                        console.error('Upload error:', error);
                        showToast('Error uploading document: ' + error.message, 'error');
                        evAttachedDocument.classList.add('hidden');
                        evAttachDocumentText.textContent = 'Add Supporting Document';
                        evAttachDocumentBtn.disabled = false;
                        evDocumentFileInput.value = '';
                    }
                });
            }

            if (evRemoveDocument) {
                evRemoveDocument.addEventListener('click', () => {
                    evDocumentId.value = '';
                    evAttachedDocument.classList.add('hidden');
                    evAttachDocumentText.textContent = 'Add Supporting Document';
                });
            }

            // Clear document attachment when modal closes
            const originalCloseModal = closeModal;
            closeModal = () => {
                if (evDocumentId) evDocumentId.value = '';
                if (evAttachedDocument) evAttachedDocument.classList.add('hidden');
                if (evAttachDocumentText) evAttachDocumentText.textContent = 'Add Supporting Document';
                originalCloseModal();
            };

            saveAddEvent && saveAddEvent.addEventListener('click', async () => {
                // Get event data from modal
                const title = document.getElementById('evTitle').value || 'Untitled Event';
                const evDateInput = document.getElementById('evDate');
                const date = evDatePicker ? evDatePicker.input.value : (evDateInput ? evDateInput.value : '');
                const timeRange = document.getElementById('evTimeRangeText').textContent || '--:-- -- - --:-- --';
                const location = document.getElementById('evLocation').value || '';
                const description = document.getElementById('evDesc').value || '';
                
                // Validate required fields
                if (!title.trim() || !date) {
                    showToast('Please fill in the event title and date.', 'warning');
                    return;
                }
                
                // Parse time range to get start and end times
                const timeMatch = timeRange.match(/(\d{1,2}:\d{2})\s*(AM|PM)?\s*-\s*(\d{1,2}:\d{2})\s*(AM|PM)?/i);
                let startTime = '09:00:00';
                let endTime = '17:00:00';
                
                if (timeMatch) {
                    startTime = parseTime(timeMatch[1], timeMatch[2]);
                    endTime = parseTime(timeMatch[3], timeMatch[4]);
                }
                
                // Create event object for database
                const eventData = {
                    title: title.trim(),
                    type: 'event',
                    location: location.trim(),
                    start_time: startTime,
                    end_time: endTime,
                    date: date,
                    category: 'General',
                    description: description.trim(),
                    image_url: getRandomEventImage(),
                    eligible_for_awards: 0
                };
                
                try {
                    // Get document ID and Image Path if attached
                    const documentId = document.getElementById('evDocumentId').value || null;
                    const imagePath = document.getElementById('evImagePath').value || null;
                    
                    // Save to database
                    const eventPayload = {
                        title: eventData.title,
                        description: eventData.description,
                        event_date: eventData.date,
                        start_time: eventData.start_time,
                        end_time: eventData.end_time,
                        location: eventData.location,
                        status: 'planned',
                        document_id: documentId,
                        image_path: imagePath
                    };

                    const modal = document.getElementById('addEventModal');
                    const isEdit = modal && modal.dataset.mode === 'edit';
                    const editId = modal ? modal.dataset.eventId : null;
                    
                    const url = isEdit ? `api/events.php?id=${editId}` : 'api/events.php?action=create';
                    const method = isEdit ? 'PUT' : 'POST';

                    const response = await fetch(url, {
                        method: method,
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(eventPayload)
                    });
                    
                    let result;
                    if (response.ok) {
                        const responseText = await response.text();
                        try {
                            result = JSON.parse(responseText);
                        } catch (parseError) {
                            console.error('Failed to parse save response as JSON:', parseError);
                            throw new Error('API returned invalid JSON');
                        }
                    } else {
                        const respText = await response.text().catch(()=> '');
                        throw new Error(`HTTP ${response.status}: ${response.statusText}${respText ? ' - ' + respText : ''}`);
                    }
                    
                    if (response.ok && result.success) {
                        // Database save successful
                        
                        // Trigger auto-analysis
                        const finalEventId = isEdit ? editId : result.id;
                        analyzeEvent({
                            event_id: finalEventId,
                            title: eventPayload.title,
                            description: eventPayload.description,
                            document_id: eventPayload.document_id
                        });

                        // Re-fetch from DB so UI mirrors server state
                        if (typeof loadEventsFromDatabase === 'function') {
                            await loadEventsFromDatabase();
                        }
                        
                        // Clear form
                        document.getElementById('evTitle').value = '';
                        if(evDatePicker) {
                            evDatePicker.clear();
                        } else if(document.getElementById('evDate')) {
                            document.getElementById('evDate').value = '';
                        }
                        document.getElementById('evTimeRangeText').textContent = '--:-- -- - --:-- --';
                        document.getElementById('evLocation').value = '';
                        document.getElementById('evDesc').value = '';
                        if (evDocumentId) evDocumentId.value = '';
                        if (evAttachedDocument) evAttachedDocument.classList.add('hidden');
                        if (evAttachDocumentText) evAttachDocumentText.textContent = 'Add Supporting Document';
                        
                        // Reset Image Upload
                        const evImagePath = document.getElementById('evImagePath');
                        const evAddImageIcon = document.getElementById('evAddImageIcon');
                        if (evImagePath) evImagePath.value = '';
                        if (evAddImageIcon) {
                            const span = evAddImageIcon.querySelector('span');
                            if (span) {
                                span.textContent = 'image';
                                span.classList.remove('animate-spin');
                            }
                            evAddImageIcon.classList.remove('text-green-500');
                        }
                        
                        // Close modal
                        closeModal();
                        
                    } else {
                        throw new Error(result.error || 'Failed to save event to database');
                    }
                    
                } catch (error) {
                    console.error('Event save failed:', error);
                    // Keep the modal open so nothing typed is lost; nothing is written to local storage any more
                    // (that used to create ghost events that only existed in this browser).
                    showToast('Could not save the event: ' + error.message, 'error');
                }
            });

            // Helper function to parse time format
            function parseTime(timeStr, ampm) {
                if (!timeStr) return '09:00:00';
                
                let [hours, minutes] = timeStr.split(':');
                hours = parseInt(hours);
                minutes = parseInt(minutes) || 0;
                
                // Handle AM/PM
                if (ampm && ampm.toUpperCase() === 'PM' && hours !== 12) {
                    hours += 12;
                } else if (ampm && ampm.toUpperCase() === 'AM' && hours === 12) {
                    hours = 0;
                }
                
                return `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:00`;
            }

            // Function to create a fallback data URL image
            function createFallbackImage(title) {
                const canvas = document.createElement('canvas');
                canvas.width = 400;
                canvas.height = 200;
                const ctx = canvas.getContext('2d');
                
                // Create gradient background
                const gradient = ctx.createLinearGradient(0, 0, 400, 200);
                gradient.addColorStop(0, '#137fec');
                gradient.addColorStop(1, '#0c4c8d');
                
                ctx.fillStyle = gradient;
                ctx.fillRect(0, 0, 400, 200);
                
                // Add text
                ctx.fillStyle = 'white';
                ctx.font = 'bold 24px Inter, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                
                // Wrap text if too long
                const words = title.toUpperCase().split(' ');
                let line = '';
                let y = 80;
                
                for (let i = 0; i < words.length; i++) {
                    const testLine = line + words[i] + ' ';
                    const metrics = ctx.measureText(testLine);
                    const testWidth = metrics.width;
                    
                    if (testWidth > 350 && i > 0) {
                        ctx.fillText(line, 200, y);
                        line = words[i] + ' ';
                        y += 30;
                    } else {
                        line = testLine;
                    }
                }
                ctx.fillText(line, 200, y);
                
                // Add event icon
                ctx.font = '48px Material Symbols Outlined';
                ctx.fillText('📅', 200, 120);
                
                return canvas.toDataURL();
            }

            // Function to get unique random event image
            function getRandomEventImage() {
                // Use local assets from Events & Activities folder
                const eventImages = [
                    './assets/Events & Activities/1.jpg',
                    './assets/Events & Activities/2.jpg',
                    './assets/Events & Activities/3.jpg',
                    './assets/Events & Activities/4.jpg',
                    './assets/Events & Activities/5.png',
                    './assets/Events & Activities/6.jpg'
                ];
                
                return eventImages[Math.floor(Math.random() * eventImages.length)];
            }

            // Helper to check if a file path is an image
            function isImageFile(path) {
                if (!path) return false;
                return /\.(jpg|jpeg|png|gif|webp)$/i.test(path);
            }

            // Function to add event to upcoming events section
            function addEventToUpcomingSection(eventData) {
                const upcomingEventsContainer = document.getElementById('upcomingEventsContainer');
                if (!upcomingEventsContainer) return;
                
                // Default to NULL (no image) - User requested to remove random assets
                let eventImage = eventData.image_path || null;
                
                // Fallback: Use attached document if it's an image
                if (!eventImage && eventData.document_path && isImageFile(eventData.document_path)) {
                    eventImage = eventData.document_path;
                }
                
                // Create event card
                const eventCard = document.createElement('div');
                eventCard.className = 'space-y-3';
                eventCard.setAttribute('data-dynamic', 'true');
                eventCard.setAttribute('data-event-id', eventData.id);
                eventCard.innerHTML = `
                    <div class="w-full h-32 bg-gradient-to-br from-primary/20 to-primary/40 rounded-lg overflow-hidden relative">
                        ${eventImage ? `
                        <img alt="${escapeHtml(eventData.title)} banner" 
                             class="w-full h-full object-cover rounded-lg transition-opacity duration-300" 
                             src="${safeUrl(eventImage)}"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                             onload="this.nextElementSibling.style.display='none';"
                             loading="lazy"/>
                        ` : ''}
                        <div class="${eventImage ? 'hidden' : ''} absolute inset-0 bg-gradient-to-br from-primary/30 to-primary/50 rounded-lg flex items-center justify-center">
                            <div class="text-center text-white">
                                <span class="material-symbols-outlined text-4xl mb-2">event</span>
                                <p class="text-sm font-medium">${escapeHtml(String(eventData.title || '').toUpperCase())}</p>
                            </div>
                        </div>
                    </div>
                    <h4 class="font-semibold text-text-light dark:text-text-dark">${escapeHtml(String(eventData.title || '').toUpperCase())}</h4>
                    <p class="text-xs text-text-muted-light dark:text-text-muted-dark"><span class="material-symbols-outlined text-sm align-middle">location_on</span> ${escapeHtml(eventData.location || 'Location not specified')}</p>
                    <p class="text-xs text-text-muted-light dark:text-text-muted-dark"><span class="material-symbols-outlined text-sm align-middle">calendar_today</span> ${escapeHtml(formatEventDate(eventData.date))} ⋅ ${escapeHtml(eventData.timeRange)}</p>
                    ${isAdmin ? `
                        <div class="flex gap-2">
                            <button class="flex-1 bg-green-500/10 text-green-600 dark:text-green-400 font-semibold py-2 rounded-lg hover:bg-green-500/20 transition-colors text-sm update-event-btn" data-event-id="${escapeHtml(eventData.id)}" title="Update Event">
                                <span class="material-symbols-outlined text-sm align-middle">edit</span>
                            </button>
                            <button class="flex-1 bg-yellow-500/10 text-yellow-600 dark:text-yellow-400 font-semibold py-2 rounded-lg hover:bg-yellow-500/20 transition-colors text-sm cancel-event-btn" data-event-id="${escapeHtml(eventData.id)}" title="Cancel Event">
                                <span class="material-symbols-outlined text-sm align-middle">cancel</span>
                            </button>
                            <button class="flex-1 bg-red-500/10 text-red-600 dark:text-red-400 font-semibold py-2 rounded-lg hover:bg-red-500/20 transition-colors text-sm delete-event-btn" data-event-id="${escapeHtml(eventData.id)}" title="Delete Event">
                                <span class="material-symbols-outlined text-sm align-middle">delete</span>
                            </button>
                        </div>
                    ` : `
                        <button class="w-full bg-primary/10 text-primary font-semibold py-2 rounded-lg hover:bg-primary/20 transition-colors remind-me-btn" data-event-id="${escapeHtml(eventData.id)}" data-event-title="${escapeHtml(eventData.title)}" data-event-date="${escapeHtml(eventData.date)}" data-event-time="${escapeHtml(eventData.timeRange)}">Remind Me</button>
                    `}
                `;
                
                // Add to the container
                upcomingEventsContainer.appendChild(eventCard);
                
                // Limit to 6 events maximum (remove oldest dynamic events if needed)
                const dynamicEvents = upcomingEventsContainer.querySelectorAll('[data-dynamic="true"]');
                if (dynamicEvents.length > 6) {
                    dynamicEvents[0].remove(); // Remove the oldest (first) event
                }
            }

            // Function to format event date
            function formatEventDate(dateString) {
                const date = new Date(dateString);
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                return `${months[date.getMonth()]} ${date.getDate()}, ${date.getFullYear()}`;
            }

            // Parse a YYYY-MM-DD or other date string to a local Date at 00:00
            function parseDateOnly(dateString) {
                if (!dateString) return new Date('Invalid Date');
                // Prefer explicit midnight to avoid timezone shifting the day
                // If date already contains a time, new Date will respect it
                const isoMatch = /^\d{4}-\d{2}-\d{2}$/;
                if (isoMatch.test(dateString)) {
                    return new Date(`${dateString}T00:00:00`);
                }
                return new Date(dateString);
            }

            // Function to load existing events from database (via in-memory data)
            function loadUpcomingEvents() {
                // Use in-memory events if available, otherwise fetch from database
                if (window.currentEvents) {
                    loadUpcomingEventsFromData(window.currentEvents);
                    return;
                }
                // Fallback: show empty state
                const upcomingEventsContainer = document.getElementById('upcomingEventsContainer');
                if (upcomingEventsContainer) {
                    upcomingEventsContainer.innerHTML = '<div class="col-span-3 text-center text-text-muted-light dark:text-text-muted-dark py-6">No upcoming events yet.</div>';
                }
            }
            
            // Helper function to load upcoming events from data array
            function loadUpcomingEventsFromData(events) {
                const savedEvents = Array.isArray(events) ? events : [];
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                const futureEvents = savedEvents
                    .filter(event => {
                        const eventDate = parseDateOnly(event.date);
                        const isFuture = eventDate >= today;
                        return isFuture;
                    })
                    .sort((a, b) => new Date(a.date) - new Date(b.date))
                    .slice(0, 3);
                const upcomingSection = document.getElementById('upcomingEventsSection');
                const upcomingEventsContainer = document.getElementById('upcomingEventsContainer');
                if (!upcomingEventsContainer) return;
                // Always clear any static/demo content
                upcomingEventsContainer.innerHTML = '';
                if (futureEvents.length === 0) {
                    // Show empty state
                    const empty = document.createElement('div');
                    empty.className = 'col-span-3 text-center text-text-muted-light dark:text-text-muted-dark py-6';
                    empty.textContent = 'No upcoming events yet.';
                    upcomingEventsContainer.appendChild(empty);
                    if (upcomingSection) upcomingSection.classList.remove('hidden');
                    return;
                }
                // We have future events; show section and render
                if (upcomingSection) upcomingSection.classList.remove('hidden');
                futureEvents.forEach(event => addEventToUpcomingSection(event));
            }

            // Function to load completed events (past events) from database
            function loadCompletedEvents() {
                // Use in-memory events if available, otherwise fetch from database
                if (window.currentEvents) {
                    loadCompletedEventsFromData(window.currentEvents);
                    return;
                }
            }
            
            // Helper function to load completed events from data array
            function loadCompletedEventsFromData(events) {
                let savedEvents = Array.isArray(events) ? events : [];
                
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                
                // Filter past events and sort by date (most recent first)
                const pastEvents = savedEvents
                    .filter(event => parseDateOnly(event.date) < today)
                    .sort((a, b) => new Date(b.date) - new Date(a.date))
                    .slice(0, 6); // Show up to 6 completed events
                
                const completedSection = document.getElementById('completedEventsSection');
                const completedEventsContainer = document.getElementById('completedEventsContainer');
                if (!completedEventsContainer) return;
                
                // If we have past events, replace the static content
                // Always replace content
                completedEventsContainer.innerHTML = '';
                if (pastEvents.length === 0) {
                    // Show the section with an empty state when there are no past events
                    if (completedSection) completedSection.classList.remove('hidden');
                    const empty = document.createElement('div');
                    empty.className = 'col-span-3 text-center text-text-muted-light dark:text-text-muted-dark py-6';
                    empty.textContent = 'No completed events yet.';
                    completedEventsContainer.appendChild(empty);
                    return;
                }
                // We have past events; show the section
                if (completedSection) completedSection.classList.remove('hidden');
                // Add past events
                pastEvents.forEach(event => { addCompletedEventCard(event); });
            }
            
            // Function to add a completed event card
            function addCompletedEventCard(eventData) {
                const completedEventsContainer = document.getElementById('completedEventsContainer');
                if (!completedEventsContainer) return;
                
                // Default to NULL (no image) - User requested to remove random assets
                let eventImage = eventData.image_path || null;
                
                // Fallback: Use attached document if it's an image
                if (!eventImage && eventData.document_path && isImageFile(eventData.document_path)) {
                    eventImage = eventData.document_path;
                }
                
                const eventCard = document.createElement('div');
                eventCard.className = 'relative rounded-lg overflow-hidden';
                
                if (eventImage) {
                    eventCard.innerHTML = `
                        <img alt="${escapeHtml(eventData.title)}" class="w-full h-24 object-cover" src="${safeUrl(eventImage)}"/>
                        <div class="absolute inset-0 bg-black/40 flex items-center justify-center">
                            <p class="text-white font-bold text-lg">${escapeHtml(String(eventData.title || '').toUpperCase())}</p>
                        </div>
                    `;
                } else {
                    eventCard.innerHTML = `
                        <div class="w-full h-24 bg-gradient-to-br from-gray-400 to-gray-600 dark:from-gray-600 dark:to-gray-800 flex items-center justify-center">
                            <p class="text-white font-bold text-lg">${escapeHtml(String(eventData.title || '').toUpperCase())}</p>
                        </div>
                    `;
                }
                
                completedEventsContainer.appendChild(eventCard);
            }
            
            // Function to show placeholder cards when no completed events exist
            function showCompletedEventsPlaceholder() { /* not used anymore */ }

            // Function to select a calendar date and load its events
            window.selectCalendarDate = function(dateString) {
                window.selectedCalendarDate = dateString;
                
                // Re-render calendar to update highlighting
                window.renderCalendar();
                
                // Load events for selected date
                loadEventsForDate(dateString);
            };

            // Function to load events for a specific date
            function loadEventsForDate(dateString) {
                const todayEventsContainer = document.getElementById('todayEventsContainer');
                const scheduledEventsTitle = document.getElementById('scheduledEventsTitle');
                if (!todayEventsContainer) return;
                
                // Use in-memory events from database (single source of truth)
                const savedEvents = window.currentEvents || [];
                const eventsForDate = savedEvents.filter(event => event.date === dateString).slice(0, 5);
                
                // Clear container
                todayEventsContainer.innerHTML = '';
                
                // Format date for display
                const dateObj = new Date(dateString);
                const formattedDate = dateObj.toLocaleDateString('en-US', { 
                    weekday: 'long', 
                    year: 'numeric', 
                    month: 'long', 
                    day: 'numeric' 
                });
                
                // Update section title
                if (scheduledEventsTitle) {
                    scheduledEventsTitle.textContent = `Events for ${formattedDate}`;
                }
                
                if (eventsForDate.length === 0) {
                    // Show "No events" message
                    todayEventsContainer.innerHTML = `
                        <div class="text-center py-8">
                            <span class="material-symbols-outlined text-4xl text-text-muted-light dark:text-text-muted-dark mb-2">event_busy</span>
                            <p class="text-text-muted-light dark:text-text-muted-dark">No events scheduled for ${formattedDate}</p>
                        </div>
                    `;
                } else {
                    // Show events for the selected date
                    eventsForDate.forEach(event => {
                        const eventElement = document.createElement('div');
                        eventElement.className = 'flex items-start space-x-3 p-3 bg-gray-50 dark:bg-gray-800 rounded-lg';
                        eventElement.innerHTML = `
                            <div class="flex-shrink-0">
                                <div class="w-2 h-2 bg-primary rounded-full mt-2"></div>
                            </div>
                            <div class="flex-1 min-w-0">
                                <h4 class="text-sm font-medium text-text-light dark:text-text-dark">${escapeHtml(String(event.title || '').toUpperCase())}</h4>
                                <p class="text-xs text-text-muted-light dark:text-text-muted-dark"><span class="material-symbols-outlined text-xs align-middle">schedule</span> ${escapeHtml(event.timeRange)}</p>
                                <p class="text-xs text-text-muted-light dark:text-text-muted-dark"><span class="material-symbols-outlined text-xs align-middle">location_on</span> ${escapeHtml(event.location || 'Location not specified')}</p>
                            </div>
                        `;
                        // Open details modal on click
                        eventElement.style.cursor = 'pointer';
                        eventElement.addEventListener('click', () => {
                            if (typeof openDetailsModalSmart === 'function') {
                                openDetailsModalSmart(event);
                            }
                        });
                        todayEventsContainer.appendChild(eventElement);
                    });
                }
            }

            // Helper function to format a date in local time as YYYY-MM-DD (not UTC)
            function formatLocalDate(date) {
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                return `${year}-${month}-${day}`;
            }

            // Function to load today's events (now just calls loadEventsForDate with today's date)
            function loadTodayEvents() {
                // Use in-memory events if available
                if (window.currentEvents) {
                    loadTodayEventsFromData(window.currentEvents);
                    return;
                }
                // Otherwise use the date-based loading
                const today = new Date();
                const todayString = formatLocalDate(today); // Use local time, not UTC
                
                // Always set today as selected (force override any previous selection)
                window.selectedCalendarDate = todayString;
                
                // Re-render calendar to update highlighting
                if (typeof window.renderCalendar === 'function') {
                    window.renderCalendar();
                }
                
                // Load events for today
                loadEventsForDate(todayString);
            }
            
            // Helper function to load today's events from data array
            function loadTodayEventsFromData(events) {
                const savedEvents = Array.isArray(events) ? events : [];
                const today = new Date();
                const todayString = formatLocalDate(today); // Use local time, not UTC
                
                // Always set today as selected (force override any previous selection)
                window.selectedCalendarDate = todayString;
                
                // Re-render calendar to update highlighting
                if (typeof window.renderCalendar === 'function') {
                    window.renderCalendar();
                }
                
                // Filter events for today
                const todayEvents = savedEvents.filter(event => event.date === todayString);
                
                // Load events for today using the existing function
                loadEventsForDate(todayString);
            }

            // Function to load events from database
            // Auto-analyze event for awards
            const analyzeEvent = async (data) => {
                const formData = new FormData();
                formData.append('award_name', data.title || '');
                formData.append('description', data.description || '');
                formData.append('event_id', data.event_id);
                formData.append('source_page', 'events');
                if (data.document_id) {
                    formData.append('document_id', data.document_id);
                }
                
                try {
                    showToast('Analyzing event eligibility...', 'info');
                    const response = await fetch('api/analyze-award.php', {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();
                    
                    if (result.success) {
                        if (result.eligible_count > 0) {
                            showToast(`Event matched ${result.eligible_count} award criteria!`, 'success');
                        } else if (result.total_count > 0) {
                            showToast(`Analysis found ${result.total_count} potential matches (Low Score).`, 'info');
                        } else {
                            showToast('Analysis complete: No matches found.', 'info');
                        }
                    } else {
                        console.error('Analysis returned error:', result);
                        showToast('Analysis warning: ' + (result.error || 'Unknown issue'), 'warning');
                    }
                } catch (error) {
                    console.error('Event analysis failed:', error);
                    // Don't show toast on network error to avoid annoyance, or show debug?
                    // Let's show it for now since user says "not working"
                    showToast('Analysis error: ' + error.message, 'error');
                }
            };

            async function loadEventsFromDatabase() {
                try {
                    // Determine if we're likely running a PHP-capable local server
                    const isFileProtocol = window.location.protocol === 'file:';
                    // Allow any HTTP/HTTPS connection to attempt server API calls
                    const isPhpServer = window.location.protocol.startsWith('http');

                    const response = await fetch(`api/events.php?action=calendar&_t=${Date.now()}`, {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        }
                    });
                    
                    if (response.ok) {
                        const contentType = response.headers.get('content-type') || '';
                        const responseText = await response.text();
                        // Guard against static servers returning raw PHP instead of executing it
                        if (responseText.trim().startsWith('<?' + 'php')) {
                            throw new Error('Non-JSON response from API (PHP not executing)');
                        }
                        const result = JSON.parse(responseText);
                        const dbEvents = result.success ? (result.events || []) : [];

                        
                        // Update calendar title immediately after loading (even if empty)
                        if (typeof window.updateCalendarTitle === 'function') {
                            window.updateCalendarTitle();
                        }

                        // Convert database events to localStorage format for compatibility
                        let convertedEvents = dbEvents.map(event => ({
                            id: event.id,
                            title: event.title || 'Untitled Event',
                            date: event.date || event.event_date,
                            timeRange: event.timeRange || (event.start_time && event.end_time ? 
                                `${event.start_time.substring(0, 5)} - ${event.end_time.substring(0, 5)}` : 'N/A'),
                            location: event.location || '',
                            description: event.description || '',
                            imageUrl: event.image_path || (event.document_path && isImageFile(event.document_path) ? event.document_path : getRandomEventImage()),
                            image_path: event.image_path,
                            document_path: event.document_path,
                            createdAt: event.createdAt || event.created_at,
                            status: event.status || 'planned'
                        }));


                        // Database is the single source of truth - no localStorage needed
                        
                        // Store events in memory for UI functions (not localStorage)
                        window.currentEvents = convertedEvents;
                        // Store all events separately for filtering
                        window.allEvents = [...convertedEvents];
                        
                        // Reload the UI with database events directly
                        loadUpcomingEventsFromData(convertedEvents);
                        loadTodayEventsFromData(convertedEvents); // This will set today's date and re-render calendar
                        loadCompletedEventsFromData(convertedEvents);
                        
                        // Populate events table - CRITICAL: Must be called to show events
                        if (typeof renderEventsTable === 'function') {
                            try {
                                applyEventFilters();
                            } catch (error) {
                                console.error('❌ Error rendering events table:', error);
                            }
                        } else {
                            console.error('❌ renderEventsTable function not found!');
                        }
                        
                        // Update calendar title and render calendar - CRITICAL: Must be called to show date cells
                        // Note: loadTodayEventsFromData already re-renders the calendar, but we do it again here to ensure it's updated
                        if (typeof window.updateCalendarTitle === 'function') {
                            window.updateCalendarTitle();
                        }
                        if (typeof window.renderCalendar === 'function') {
                            try {
                                window.renderCalendar();
                            } catch (error) {
                                console.error('❌ Error rendering calendar:', error);
                            }
                        } else {
                            console.error('❌ window.renderCalendar function not found!');
                        }
                        
                        return true;
                    } else {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }
                } catch (error) {
                    console.error('Error loading events:', error);
                    
                    // Update calendar title even on error
                    if (typeof window.updateCalendarTitle === 'function') {
                        window.updateCalendarTitle();
                    }
                    
                    // Show empty states instead of an old browser copy. (The old fallback re-read
                    // localStorage 'upcomingEvents' – ghost/deleted events – and loadUpcomingEvents() then
                    // called loadEventsFromDatabase() again, retrying forever while the API was down.)
                    window.allEvents = [];
                    window.currentEvents = [];
                    loadUpcomingEventsFromData([]);
                    loadTodayEventsFromData([]);
                    loadCompletedEventsFromData([]);
                    try { applyEventFilters(); } catch (e) { renderEventsTable([]); }
                    showToast('Could not load events. Please refresh the page.', 'error');

                    // Initialize calendar even with no events - CRITICAL: Must be called to show date cells
                    if (typeof window.renderCalendar === 'function') {
                        try {
                            window.renderCalendar();
                        } catch (error) {
                            console.error('❌ Error rendering calendar (fallback):', error);
                        }
                    } else {
                        console.error('❌ window.renderCalendar function not found (fallback)!');
                    }
                    
                    return false;
                }
            }

            // Function to render events in table format
            function renderEventsTable(events, hasActiveFilters = false) {
                const tableBody = document.getElementById('eventsTableBody');
                if (!tableBody) return;

                // Clear existing rows
                tableBody.innerHTML = '';

                // Show empty state if no events
                if (!Array.isArray(events) || events.length === 0) {
                    const emptyRow = document.createElement('tr');
                    const emptyMessage = hasActiveFilters 
                        ? 'No events match your current filters. Try adjusting your filter criteria.'
                        : 'Click "Add Event" to create your first event';
                    emptyRow.innerHTML = `
                        <td colspan="6" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <span class="material-symbols-outlined text-6xl text-gray-400 dark:text-gray-500 mb-4">event</span>
                                <p class="text-lg font-medium text-text-muted-light dark:text-text-muted-dark mb-2">No events found</p>
                                <p class="text-sm text-text-muted-light dark:text-text-muted-dark">${emptyMessage}</p>
                            </div>
                        </td>
                    `;
                    tableBody.appendChild(emptyRow);
                    return;
                }
                

                // Add rows for each event
                events.forEach(event => {
                    const row = document.createElement('tr');
                    row.className = 'border-b border-border-light dark:border-border-dark';
                    
                    const eventDate = event.date || event.event_date || 'N/A';
                    const eventTime = event.timeRange || event.time || 'N/A';
                    const eventLocation = event.location || 'N/A';
                    const eventTitle = event.title || 'Untitled Event';
                    
                    // Determine status
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    const eventDateObj = new Date(eventDate);
                    eventDateObj.setHours(0, 0, 0, 0);
                    
                    let statusText = 'Upcoming';
                    let statusClass = 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300';
                    
                    if (eventDateObj < today) {
                        statusText = 'Completed';
                        statusClass = 'bg-gray-100 text-gray-800 dark:bg-gray-900/50 dark:text-gray-300';
                    } else if (eventDateObj.getTime() === today.getTime()) {
                        statusText = 'Today';
                        statusClass = 'bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300';
                    }

                    // Format date
                    let formattedDate = 'N/A';
                    if (eventDate !== 'N/A') {
                        try {
                            const date = new Date(eventDate);
                            formattedDate = date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
                        } catch (e) {
                            formattedDate = eventDate;
                        }
                    }

                    row.innerHTML = `
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-text-light dark:text-text-dark text-left">
                            ${escapeHtml(eventTitle)}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-text-muted-light dark:text-text-muted-dark text-center">
                            ${escapeHtml(formattedDate)}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-text-muted-light dark:text-text-muted-dark text-center">
                            ${escapeHtml(eventTime)}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-text-muted-light dark:text-text-muted-dark text-center">
                            ${escapeHtml(eventLocation)}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-center">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusClass}">
                                ${statusText}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-center">
                            <div class="flex items-center justify-center gap-2">
                                <button class="p-2 rounded-md hover:bg-gray-100 dark:hover:bg-slate-700 text-primary view-event-btn" data-event-id="${escapeHtml(event.id)}" aria-label="View" title="View Details">
                                    <span class="material-symbols-outlined text-base">visibility</span>
                                </button>
                                ${isAdmin ? `
                                    <button class="p-2 rounded-md hover:bg-gray-100 dark:hover:bg-slate-700 text-primary update-event-btn" data-event-id="${escapeHtml(event.id)}" aria-label="Edit" title="Edit Event">
                                        <span class="material-symbols-outlined text-base">edit</span>
                                    </button>
                                    <button class="p-2 rounded-md hover:bg-gray-100 dark:hover:bg-slate-700 text-red-600 dark:text-red-400 delete-event-btn" data-event-id="${escapeHtml(event.id)}" aria-label="Delete" title="Delete Event">
                                        <span class="material-symbols-outlined text-base">delete</span>
                                    </button>
                                ` : ''}
                            </div>
                        </td>
                    `;
                    
                    tableBody.appendChild(row);
                    
                    // Add event listener for view button
                    const viewBtn = row.querySelector('.view-event-btn');
                    if (viewBtn) {
                        viewBtn.addEventListener('click', function(e) {
                            e.stopPropagation();
                            if (typeof openDetailsModalSmart === 'function') {
                                openDetailsModalSmart(event);
                            }
                        });
                    }
                });
            }

            // Event filtering and sorting functionality
            let eventCurrentFilter = {
                status: 'all',
                location: '',
                dateFrom: '',
                dateTo: ''
            };
            
            let eventCurrentSort = {
                field: 'date',
                direction: 'desc'
            };
            
            function applyEventFilters() {
                // Get all events from memory or use empty array
                let filteredEvents = [...(window.allEvents || window.currentEvents || [])];
                
                // Apply filters
                filteredEvents = filteredEvents.filter(event => {
                    const eventDate = event.date || event.event_date || '';
                    const eventLocation = (event.location || '').toLowerCase();
                    
                    // Status filter
                    if (eventCurrentFilter.status !== 'all') {
                        const today = new Date();
                        today.setHours(0, 0, 0, 0);
                        const eventDateObj = new Date(eventDate);
                        eventDateObj.setHours(0, 0, 0, 0);
                        
                        let eventStatus = 'upcoming';
                        if (eventDateObj < today) {
                            eventStatus = 'completed';
                        } else if (eventDateObj.getTime() === today.getTime()) {
                            eventStatus = 'today';
                        }
                        
                        if (eventStatus !== eventCurrentFilter.status) {
                            return false;
                        }
                    }
                    
                    // Location filter
                    if (eventCurrentFilter.location && !eventLocation.includes(eventCurrentFilter.location.toLowerCase())) {
                        return false;
                    }
                    
                    // Date range filter
                    if (eventCurrentFilter.dateFrom) {
                        const fromDate = new Date(eventCurrentFilter.dateFrom);
                        fromDate.setHours(0, 0, 0, 0);
                        const eventDateObj = new Date(eventDate);
                        eventDateObj.setHours(0, 0, 0, 0);
                        if (eventDateObj < fromDate) {
                            return false;
                        }
                    }
                    
                    if (eventCurrentFilter.dateTo) {
                        const toDate = new Date(eventCurrentFilter.dateTo);
                        toDate.setHours(23, 59, 59, 999);
                        const eventDateObj = new Date(eventDate);
                        eventDateObj.setHours(23, 59, 59, 999);
                        if (eventDateObj > toDate) {
                            return false;
                        }
                    }
                    
                    return true;
                });
                
                // Apply sorting
                filteredEvents.sort((a, b) => {
                    let aValue, bValue;
                    
                    switch (eventCurrentSort.field) {
                        case 'title':
                            aValue = (a.title || '').toLowerCase();
                            bValue = (b.title || '').toLowerCase();
                            return eventCurrentSort.direction === 'asc' 
                                ? aValue.localeCompare(bValue)
                                : bValue.localeCompare(aValue);
                        
                        case 'date':
                            aValue = new Date(a.date || a.event_date || 0);
                            bValue = new Date(b.date || b.event_date || 0);
                            return eventCurrentSort.direction === 'asc'
                                ? aValue - bValue
                                : bValue - aValue;
                        
                        case 'location':
                            aValue = (a.location || '').toLowerCase();
                            bValue = (b.location || '').toLowerCase();
                            return eventCurrentSort.direction === 'asc'
                                ? aValue.localeCompare(bValue)
                                : bValue.localeCompare(aValue);
                        
                        case 'status':
                            const today = new Date();
                            today.setHours(0, 0, 0, 0);
                            const aDate = new Date(a.date || a.event_date || 0);
                            aDate.setHours(0, 0, 0, 0);
                            const bDate = new Date(b.date || b.event_date || 0);
                            bDate.setHours(0, 0, 0, 0);
                            
                            let aStatus = 'upcoming';
                            if (aDate < today) aStatus = 'completed';
                            else if (aDate.getTime() === today.getTime()) aStatus = 'today';
                            
                            let bStatus = 'upcoming';
                            if (bDate < today) bStatus = 'completed';
                            else if (bDate.getTime() === today.getTime()) bStatus = 'today';
                            
                            return eventCurrentSort.direction === 'asc'
                                ? aStatus.localeCompare(bStatus)
                                : bStatus.localeCompare(aStatus);
                        
                        default:
                            return 0;
                    }
                });
                
                // Check if any filters are active
                const hasActiveFilters = eventCurrentFilter.status !== 'all' || 
                                       eventCurrentFilter.location || 
                                       eventCurrentFilter.dateFrom || 
                                       eventCurrentFilter.dateTo;
                
                // Render filtered and sorted events
                renderEventsTable(filteredEvents, hasActiveFilters);
            }
            
            function updateEventFilterUI() {
                // Clear all indicators
                document.querySelectorAll('.event-filter-indicator').forEach(indicator => {
                    indicator.classList.add('hidden');
                });
                
                // Show current filter indicators
                if (eventCurrentFilter.status !== 'all') {
                    const activeOption = document.querySelector(`[data-filter="status"][data-value="${eventCurrentFilter.status}"]`);
                    if (activeOption) {
                        activeOption.querySelector('.event-filter-indicator')?.classList.remove('hidden');
                    }
                } else {
                    const allOption = document.querySelector(`[data-filter="status"][data-value="all"]`);
                    if (allOption) {
                        allOption.querySelector('.event-filter-indicator')?.classList.remove('hidden');
                    }
                }
                
                // Update filter button text
                const activeFilters = [];
                if (eventCurrentFilter.status !== 'all') activeFilters.push(eventCurrentFilter.status.charAt(0).toUpperCase() + eventCurrentFilter.status.slice(1));
                if (eventCurrentFilter.location) activeFilters.push('Location');
                if (eventCurrentFilter.dateFrom || eventCurrentFilter.dateTo) activeFilters.push('Date');
                
                const filterText = document.getElementById('eventFilterText');
                if (filterText) {
                    filterText.textContent = activeFilters.length > 0 ? `Filter (${activeFilters.length})` : 'Filter';
                }
            }
            
            function updateEventSortUI() {
                // Clear all indicators
                document.querySelectorAll('.event-sort-indicator').forEach(indicator => {
                    indicator.classList.add('hidden');
                });
                
                // Show current sort indicator
                const activeOption = document.querySelector(`[data-sort="${eventCurrentSort.field}"][data-direction="${eventCurrentSort.direction}"]`);
                if (activeOption) {
                    activeOption.querySelector('.event-sort-indicator')?.classList.remove('hidden');
                }
            }
            
            // Initialize filter and sort event listeners
            function initializeEventFilters() {
                const filterBtn = document.getElementById('eventFilterBtn');
                const filterDropdown = document.getElementById('eventFilterDropdown');
                const sortBtn = document.getElementById('eventSortBtn');
                const sortDropdown = document.getElementById('eventSortDropdown');
                
                if (!filterBtn || !filterDropdown || !sortBtn || !sortDropdown) {
                    setTimeout(initializeEventFilters, 200);
                    return;
                }
                
                // Prevent double initialization
                if (filterBtn.hasAttribute('data-initialized')) {
                    return;
                }
                
                filterBtn.setAttribute('data-initialized', 'true');
                sortBtn.setAttribute('data-initialized', 'true');
                
                const filterOptions = document.querySelectorAll('.event-filter-option');
                const sortOptions = document.querySelectorAll('.event-sort-option');
                const clearFilterBtn = document.getElementById('eventClearFilter');
                const clearSortBtn = document.getElementById('eventClearSort');
                const locationFilter = document.getElementById('eventLocationFilter');
                const dateFromFilterInput = document.getElementById('eventDateFromFilter');
                const dateToFilterInput = document.getElementById('eventDateToFilter');
                const dateFromFilter = eventDateFromFilterPicker ? eventDateFromFilterPicker.input.value : (dateFromFilterInput ? dateFromFilterInput.value : '');
                const dateToFilter = eventDateToFilterPicker ? eventDateToFilterPicker.input.value : (dateToFilterInput ? dateToFilterInput.value : '');
                
                // Note: Button toggle functionality is handled by standalone script at end of page
                // This function only handles filter/sort option interactions
                    
                    // Filter option clicks
                    filterOptions.forEach(option => {
                        option.addEventListener('click', function() {
                            const filter = this.dataset.filter;
                            const value = this.dataset.value;
                            
                            if (filter === 'status') {
                                eventCurrentFilter.status = value;
                                updateEventFilterUI();
                                applyEventFilters();
                                filterDropdown?.classList.add('hidden');
                            }
                        });
                    });
                    
                    // Sort option clicks
                    sortOptions.forEach(option => {
                        option.addEventListener('click', function() {
                            eventCurrentSort.field = this.dataset.sort;
                            eventCurrentSort.direction = this.dataset.direction;
                            updateEventSortUI();
                            applyEventFilters();
                            sortDropdown?.classList.add('hidden');
                        });
                    });
                    
                    // Location filter input
                    if (locationFilter) {
                        locationFilter.addEventListener('input', function() {
                            eventCurrentFilter.location = this.value.trim();
                            updateEventFilterUI();
                            applyEventFilters();
                        });
                    }
                    
                    // Date filters
                    if (dateFromFilter) {
                        dateFromFilter.addEventListener('change', function() {
                            eventCurrentFilter.dateFrom = this.value;
                            updateEventFilterUI();
                            applyEventFilters();
                        });
                    }
                    
                    if (dateToFilter) {
                        dateToFilter.addEventListener('change', function() {
                            eventCurrentFilter.dateTo = this.value;
                            updateEventFilterUI();
                            applyEventFilters();
                        });
                    }
                    
                    // Clear filters
                    if (clearFilterBtn) {
                        clearFilterBtn.addEventListener('click', function() {
                            eventCurrentFilter = {
                                status: 'all',
                                location: '',
                                dateFrom: '',
                                dateTo: ''
                            };
                            if (locationFilter) locationFilter.value = '';
                            if (dateFromFilter) dateFromFilter.value = '';
                            if (dateToFilter) dateToFilter.value = '';
                            updateEventFilterUI();
                            applyEventFilters();
                            filterDropdown?.classList.add('hidden');
                        });
                    }
                    
                    // Clear sort
                    if (clearSortBtn) {
                        clearSortBtn.addEventListener('click', function() {
                            eventCurrentSort = {
                                field: 'date',
                                direction: 'desc'
                            };
                            updateEventSortUI();
                            applyEventFilters();
                            sortDropdown?.classList.add('hidden');
                        });
                    }
                    
                // Initialize UI
                updateEventFilterUI();
                updateEventSortUI();
            }

            // Disable demo seeding: no sample events
            function createSamplePastEvents() { /* intentionally no-op */ }

            // Load events when page loads - try database first, fallback to localStorage
            loadEventsFromDatabase();
            
            // Demo seeding disabled
            

            // Reminder System Functionality
            let currentReminderEvent = null;

            // Function to open reminder modal
            function openReminderModal(eventData) {
                currentReminderEvent = eventData;
                const modal = document.getElementById('reminderModal');
                const titleElement = document.getElementById('reminderEventTitle');
                const dateTimeElement = document.getElementById('reminderEventDateTime');
                const datePrev = document.getElementById('customDatePreview');
                const timePrev = document.getElementById('customTimePreview');
                
                if (modal && titleElement && dateTimeElement) {
                    titleElement.textContent = eventData.title || 'Event';
                    const formattedDate = formatEventDate(eventData.date);
                    dateTimeElement.textContent = `${formattedDate} ⋅ ${eventData.timeRange}`;
                    if (datePrev) datePrev.textContent = formattedDate;
                    if (timePrev) timePrev.textContent = (eventData.timeRange || '').split('-')[0]?.trim() || '—';
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                }
            }

            // Function to close reminder modal
            function closeReminderModal() {
                const modal = document.getElementById('reminderModal');
                if (modal) {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    currentReminderEvent = null;
                    
                    // Reset form
                    document.querySelectorAll('input[name="reminderTime"]').forEach(radio => {
                        radio.checked = false;
                    });
                    document.getElementById('customDays').value = '';
                    document.getElementById('customDate').value = '';
                    document.getElementById('customTime').value = '';
                }
            }

            // Function to set reminder
            async function setReminder() {
                if (!currentReminderEvent) return;

                const selectedReminder = document.querySelector('input[name="reminderTime"]:checked');
                if (!selectedReminder) {
                    showToast('Please select a reminder time.', 'warning');
                    return;
                }

                let reminderTime = null;
                const eventDate = new Date(currentReminderEvent.date);
                
                // Calculate reminder time based on selection
                switch (selectedReminder.value) {
                    case '1hour':
                        reminderTime = new Date(eventDate.getTime() - (60 * 60 * 1000)); // 1 hour before
                        break;
                    case '1day':
                        reminderTime = new Date(eventDate.getTime() - (24 * 60 * 60 * 1000)); // 1 day before
                        break;
                    case '1week':
                        reminderTime = new Date(eventDate.getTime() - (7 * 24 * 60 * 60 * 1000)); // 1 week before
                        break;
                    case 'custom':
                        // Check if custom date and time are provided
                        const customDate = document.getElementById('customDate').value;
                        const customTime = document.getElementById('customTime').value;
                        const customDays = parseInt(document.getElementById('customDays').value);
                        
                        if (customDate && customTime) {
                            // Use specific date and time
                            reminderTime = new Date(`${customDate}T${customTime}`);
                        } else if (customDays && !isNaN(customDays) && customDays >= 0) {
                            // Use days before event
                            reminderTime = new Date(eventDate.getTime() - (customDays * 24 * 60 * 60 * 1000));
                        } else {
                            showToast('Please specify either a custom date & time or number of days before the event.', 'warning');
                            return;
                        }
                        break;
                }

                // Check if reminder time is in the past
                if (reminderTime <= new Date()) {
                    showToast('Reminder time cannot be in the past. Please choose a different time.', 'warning');
                    return;
                }

                // Check if reminder already exists for this event
                const savedReminders = JSON.parse(localStorage.getItem('eventReminders') || '[]');
                const existingReminder = savedReminders.find(r => r.eventId === currentReminderEvent.id);
                
                if (existingReminder) {
                    const shouldReplace = await showConfirm(`A reminder has already been set for this event.\n\nCurrent reminder: ${formatReminderDate(new Date(existingReminder.reminderTime))}\n\nDo you want to replace it with a new reminder?`, 'Replace Reminder', 'Replace', 'Cancel');
                    
                    if (shouldReplace) {
                        // Remove existing reminder
                        const updatedReminders = savedReminders.filter(r => r.eventId !== currentReminderEvent.id);
                        localStorage.setItem('eventReminders', JSON.stringify(updatedReminders));
                        updateReminderButton(currentReminderEvent.id, false);
                    } else {
                        return; // User cancelled
                    }
                }

                // Store reminder
                const reminder = {
                    id: Date.now(),
                    eventId: currentReminderEvent.id,
                    eventTitle: currentReminderEvent.title,
                    eventDate: currentReminderEvent.date,
                    eventTime: currentReminderEvent.timeRange,
                    reminderTime: reminderTime.toISOString(),
                    reminderType: selectedReminder.value,
                    createdAt: new Date().toISOString()
                };

                // Save to localStorage
                savedReminders.push(reminder);
                localStorage.setItem('eventReminders', JSON.stringify(savedReminders));

                // Show confirmation with more details
                const confirmationMessage = `Reminder set successfully!\n\nEvent: ${currentReminderEvent.title}\nReminder Time: ${formatReminderDate(reminderTime)}\n\nYou will be notified at this time.`;
                showToast(confirmationMessage, 'success');
                
                // Close modal
                closeReminderModal();

                // Update button text to show reminder is set
                updateReminderButton(currentReminderEvent.id, true);
            }

            // Function to format reminder date
            function formatReminderDate(date) {
                const now = new Date();
                const reminderDate = new Date(date);
                
                // Get dates without time for comparison
                const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                const reminderDay = new Date(reminderDate.getFullYear(), reminderDate.getMonth(), reminderDate.getDate());
                const tomorrow = new Date(today);
                tomorrow.setDate(tomorrow.getDate() + 1);
                
                // Calculate difference in days
                const diffTime = reminderDay.getTime() - today.getTime();
                const diffDays = Math.round(diffTime / (1000 * 60 * 60 * 24));
                
                if (diffDays === 0) {
                    return 'today at ' + reminderDate.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                } else if (diffDays === 1) {
                    return 'tomorrow at ' + reminderDate.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                } else if (diffDays > 1) {
                    return `in ${diffDays} days at ` + reminderDate.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                } else {
                    return reminderDate.toLocaleDateString() + ' at ' + reminderDate.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                }
            }

            // Helper functions for reminder modal
            function setToday() {
                const today = new Date();
                const dateString = today.toISOString().split('T')[0]; // Format: YYYY-MM-DD
                document.getElementById('customDate').value = dateString;
            }
            
            function setCurrentTime() {
                const now = new Date();
                const timeString = now.toTimeString().slice(0, 5); // Format: HH:MM
                document.getElementById('customTime').value = timeString;
            }
            
            // Make functions globally available
            window.setToday = setToday;
            window.setCurrentTime = setCurrentTime;

            // Function to update reminder button state
            function updateReminderButton(eventId, hasReminder) {
                const button = document.querySelector(`button[data-event-id="${eventId}"]`);
                if (button) {
                    if (hasReminder) {
                        button.textContent = 'Reminder Set ✓';
                        button.classList.add('bg-green-100', 'text-green-700', 'dark:bg-green-900/20', 'dark:text-green-400');
                        button.classList.remove('bg-primary/10', 'text-primary');
                    } else {
                        button.textContent = 'Remind Me';
                        button.classList.remove('bg-green-100', 'text-green-700', 'dark:bg-green-900/20', 'dark:text-green-400');
                        button.classList.add('bg-primary/10', 'text-primary');
                    }
                }
            }

            // Function to check for reminders
            function checkReminders() {
                let savedReminders = JSON.parse(localStorage.getItem('eventReminders') || '[]');
                // Forget reminders for events that were deleted on the server
                if (Array.isArray(window.allEvents)) {
                    const ids = new Set(window.allEvents.map(e => String(e.id)));
                    const kept = savedReminders.filter(r => ids.has(String(r.eventId)));
                    if (kept.length !== savedReminders.length) {
                        savedReminders = kept;
                        localStorage.setItem('eventReminders', JSON.stringify(kept));
                    }
                }
                const shownNotifications = JSON.parse(localStorage.getItem('shownNotifications') || '[]');
                const now = new Date();
                
                savedReminders.forEach(reminder => {
                    const reminderTime = new Date(reminder.reminderTime);
                    
                    // Check if it's time to show the reminder (within 1 minute)
                    if (Math.abs(now.getTime() - reminderTime.getTime()) <= 60000) {
                        // Check if notification has already been shown for this reminder
                        const alreadyShown = shownNotifications.some(shown => shown.reminderId === reminder.id);
                        
                        if (!alreadyShown) {
                            showNotification(reminder);
                            
                            // Mark notification as shown
                            shownNotifications.push({
                                reminderId: reminder.id,
                                eventId: reminder.eventId,
                                shownAt: now.toISOString()
                            });
                            
                            // Keep only last 100 shown notifications to prevent storage bloat
                            if (shownNotifications.length > 100) {
                                shownNotifications.splice(0, shownNotifications.length - 100);
                            }
                            localStorage.setItem('shownNotifications', JSON.stringify(shownNotifications));
                        }
                        
                        // Remove the reminder after showing (regardless of whether notification was shown)
                        const updatedReminders = savedReminders.filter(r => r.id !== reminder.id);
                        localStorage.setItem('eventReminders', JSON.stringify(updatedReminders));
                        
                        // Update button state
                        updateReminderButton(reminder.eventId, false);
                    }
                });
            }

            // Function to show notification
            function showNotification(reminder) {
                // Request notification permission if not already granted
                const hasNotificationApi = 'Notification' in window;
                if (hasNotificationApi && Notification.permission === 'default') {
                    Notification.requestPermission();
                }
                
                if (hasNotificationApi && Notification.permission === 'granted') {
                    // Use a unique tag to prevent duplicate browser notifications
                    const notificationTag = `reminder-${reminder.eventId}-${reminder.id}`;
                    
                    const notification = new Notification(`Event Reminder: ${reminder.eventTitle}`, {
                        body: `Your event is coming up on ${formatEventDate(reminder.eventDate)} at ${reminder.eventTime}`,
                        icon: 'assets/images/cpu-logo.png',
                        tag: notificationTag, // Browser will replace any existing notification with same tag
                        requireInteraction: true
                    });
                    
                    // Auto-close after 10 seconds
                    setTimeout(() => notification.close(), 10000);
                } else {
                    // Fallback to alert if notifications are not allowed
                    showToast(`Reminder: ${reminder.eventTitle}\nYour event is coming up on ${formatEventDate(reminder.eventDate)} at ${reminder.eventTime}`, 'info', 8000);
                }
            }
            
            // Function to clean up old shown notifications (call this periodically)
            function cleanupOldNotifications() {
                const shownNotifications = JSON.parse(localStorage.getItem('shownNotifications') || '[]');
                const oneWeekAgo = new Date(Date.now() - 7 * 24 * 60 * 60 * 1000);
                
                const recentNotifications = shownNotifications.filter(shown => 
                    new Date(shown.shownAt) > oneWeekAgo
                );
                
                if (recentNotifications.length !== shownNotifications.length) {
                    localStorage.setItem('shownNotifications', JSON.stringify(recentNotifications));
                }
            }

            // Event listeners for reminder modal
            document.addEventListener('click', (e) => {
                // Handle "Remind Me" button clicks
                if (e.target.classList.contains('remind-me-btn')) {
                    const eventData = {
                        id: e.target.getAttribute('data-event-id'),
                        title: e.target.getAttribute('data-event-title'),
                        date: e.target.getAttribute('data-event-date'),
                        timeRange: e.target.getAttribute('data-event-time')
                    };
                    openReminderModal(eventData);
                }
                
                // Handle modal close buttons - check both the button and its child elements
                if (e.target.id === 'closeReminderModal' || 
                    e.target.closest('#closeReminderModal') || 
                    e.target.id === 'cancelReminder') {
                    closeReminderModal();
                }
                
                // Handle set reminder button
                if (e.target.id === 'setReminder') {
                    setReminder();
                }
                
                // Handle custom inputs
                if (e.target.id === 'customDays' || e.target.id === 'customDate' || e.target.id === 'customTime') {
                    document.querySelector('input[name="reminderTime"][value="custom"]').checked = true;
                }
                
                // Handle clicking outside the modal to close it
                if (e.target.id === 'reminderModal') {
                    closeReminderModal();
                }
            });

            // Check reminders every minute
            setInterval(checkReminders, 60000);
            
            // Clean up old notifications every hour
            setInterval(cleanupOldNotifications, 60 * 60 * 1000);
            
            // Run cleanup once on page load
            cleanupOldNotifications();

            // Check for existing reminders on page load
            setTimeout(() => {
                const savedReminders = JSON.parse(localStorage.getItem('eventReminders') || '[]');
                savedReminders.forEach(reminder => {
                    updateReminderButton(reminder.eventId, true);
                });
            }, 1000);

            // Reminder modal close / cancel buttons (DOM is already ready here)
            document.getElementById('closeReminderModal')?.addEventListener('click', closeReminderModal);
            document.getElementById('cancelReminder')?.addEventListener('click', closeReminderModal);

            // Fetch and render award-eligible cards
            const renderEligibleState = () => {};

            // Details modal (simple)
            const ensureDetailsModal = () => {
                if (document.getElementById('eventDetailsModal')) return;
                const modal = document.createElement('div');
                modal.id = 'eventDetailsModal';
                modal.className = 'fixed inset-0 bg-black/30 hidden items-center justify-center z-[9999]';
                modal.innerHTML = `
                  <div class="bg-white dark:bg-card-dark rounded-2xl shadow-2xl w-full max-w-xl mx-4 max-h-[85vh] overflow-y-auto border border-border-light dark:border-border-dark">
                    <div class="p-4 border-b border-border-light dark:border-border-dark flex items-center justify-between">
                      <h3 class="text-lg font-semibold text-text-light dark:text-text-dark">Event Details</h3>
                      <button class="rounded-full p-2 hover:bg-gray-100 dark:hover:bg-white/10" id="closeEventDetails"><span class="material-symbols-outlined text-text-light dark:text-text-dark">close</span></button>
                    </div>
                    <div id="eventDetailsBody" class="p-4 grid gap-3 text-sm"></div>
                    <div class="p-4 border-t border-border-light dark:border-border-dark flex items-center justify-end gap-2">
                      <button id="deleteEventBtn" class="px-3 py-1.5 text-sm rounded-lg bg-red-600 text-white hover:bg-red-700">Delete</button>
                    </div>
                  </div>`;
                document.body.appendChild(modal);
                modal.querySelector('#closeEventDetails').addEventListener('click', () => closeDetailsModal());
                modal.addEventListener('click', (e)=>{ if(e.target===modal) closeDetailsModal(); });
            };
            // Helper: remove from localStorage and refresh UI
            const removeEventLocally = (evt) => {
                if (!evt) return;
                const keep = (e) => String(e.id) !== String(evt.id);
                window.allEvents = (window.allEvents || []).filter(keep);
                window.currentEvents = (window.currentEvents || []).filter(keep);
                loadUpcomingEventsFromData(window.currentEvents);
                loadTodayEventsFromData(window.currentEvents);
                loadCompletedEventsFromData(window.currentEvents);
                try { applyEventFilters(); } catch (_) {}
            };
            const openDetailsModal = async (id) => {
                ensureDetailsModal();
                const modal = document.getElementById('eventDetailsModal');
                const body = document.getElementById('eventDetailsBody');
                const delBtn = document.getElementById('deleteEventBtn');
                body.innerHTML = '<div class="text-center text-text-muted-light dark:text-text-muted-dark">Loading...</div>';
                modal.classList.remove('hidden'); modal.classList.add('flex');
                try {
                    const res = await fetch(`api/events.php?id=${id}`);
                    const result = await res.json();
                    if (!res.ok || !result.success || result.error) {
                        throw new Error(result.error || 'Fetch failed');
                    }
                    
                    // Extract event object from API response
                    const itm = result.event || result;
                    const eventId = itm.id || id;
                    
                    
                    // Determine image URL
                    const placeholderImage = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDAwIiBoZWlnaHQ9IjIwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZGRkIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGZvbnQtZmFtaWx5PSJBcmlhbCwgc2Fucy1zZXJpZiIgZm9udC1zaXplPSIxOCIgZmlsbD0iIzk5OSIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZHk9Ii4zZW0iPk5vIEltYWdlPC90ZXh0Pjwvc3ZnPg==';
                    const imageUrl = itm.image_path || (itm.document_path && isImageFile(itm.document_path) ? itm.document_path : (itm.image_url || placeholderImage));

                    body.innerHTML = `
                      <div class="mb-4">
                        <img src="${safeUrl(imageUrl)}" class="w-full h-48 object-cover rounded-lg shadow-sm" alt="Event image" onerror="if(this.src !== '${placeholderImage}') { this.src='${placeholderImage}'; } else { this.style.display='none'; const fallback = this.nextElementSibling; if(fallback) fallback.style.display='flex'; }"/>
                        <div class="w-full h-48 bg-gray-200 dark:bg-gray-700 rounded-lg shadow-sm flex items-center justify-center hidden">
                          <span class="text-gray-400 dark:text-gray-500 text-sm">No Image Available</span>
                        </div>
                      </div>
                      <div class="mb-4">
                        <h4 class="text-xl font-bold text-text-light dark:text-text-dark mb-1">${escapeHtml(String(itm.title || '').toUpperCase())}</h4>
                        <p class="text-sm text-text-muted-light dark:text-text-muted-dark flex items-center gap-1"><span class="material-symbols-outlined text-sm">location_on</span> ${escapeHtml(itm.location || 'No location specified')}</p>
                      </div>
                      <div class="mb-4">
                        <p class="text-sm text-text-light dark:text-text-dark whitespace-pre-wrap">${escapeHtml(itm.description || 'No description provided.')}</p>
                      </div>
                      <div class="grid grid-cols-2 gap-4 text-sm border-t border-border-light dark:border-border-dark pt-4">
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Date</span><p class="font-medium text-text-light dark:text-text-dark">${itm.event_date || itm.date ? new Date(itm.event_date || itm.date).toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) : ''}</p></div>
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Time</span><p class="font-medium text-text-light dark:text-text-dark">${escapeHtml(itm.start_time ? String(itm.start_time).substring(0,5) : '')} - ${escapeHtml(itm.end_time ? String(itm.end_time).substring(0,5) : '')}</p></div>
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Status</span><p class="font-medium text-text-light dark:text-text-dark capitalize">${escapeHtml(itm.status || 'Planned')}</p></div>
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Eligible for Awards</span><p class="font-medium text-text-light dark:text-text-dark">${itm.eligible_for_awards ? 'Yes' : 'No'}</p></div>
                      </div>
                      ${itm.document_path ? `<div class="mt-4 p-3 bg-gray-50 dark:bg-white/5 rounded-lg border border-border-light dark:border-border-dark flex items-center gap-3">
                        <span class="material-symbols-outlined text-primary">description</span>
                        <div>
                            <p class="text-xs text-text-muted-light dark:text-text-muted-dark">Attachment</p>
                            <a href="${safeUrl(itm.document_path)}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-primary hover:underline">${escapeHtml(itm.document_title || 'View Attached Document')}</a>
                        </div>
                      </div>` : ''}
                      <div class="mt-2 text-xs text-text-muted-light dark:text-text-muted-dark">Awards eligibility details will appear on the Awards page.</div>`;
                    // Wire delete
                    if (delBtn) {
                        delBtn.onclick = async () => {
                            const ok = await showConfirm('Delete this event? This cannot be undone.', 'Delete Event', 'Delete', 'Cancel');
                            if (!ok) return;
                            try {
                                const resp = await fetch(`api/events.php?id=${encodeURIComponent(eventId)}`, { 
                                    method: 'DELETE',
                                    headers: {
                                        'Content-Type': 'application/json'
                                    }
                                });
                                
                                const responseText = await resp.text();
                                
                                let j;
                                try {
                                    j = JSON.parse(responseText);
                                } catch (e) {
                                    console.error('Failed to parse JSON response:', e);
                                    throw new Error('Server returned invalid response. Check console for details.');
                                }
                                
                                
                                if (!resp.ok || j.error || !j.success) {
                                    throw new Error(j.error || j.message || 'Delete failed');
                                }
                                
                                closeDetailsModal();
                                
                                // Reload directly from database (single source of truth)
                                // No localStorage manipulation - database is authoritative
                                if (typeof loadEventsFromDatabase === 'function') {
                                    await loadEventsFromDatabase();
                                } else if (typeof loadTodayEvents === 'function') {
                                    loadTodayEvents();
                                } else {
                                    // Fallback: reload page
                                    window.location.reload();
                                }
                            } catch (err) {
                                console.error('Delete error:', err);
                                showToast('Error deleting event: ' + err.message, 'error');
                            }
                        };
                    }
                } catch {
                    body.innerHTML = '<div class="text-center text-text-muted-light dark:text-text-muted-dark">Unable to load full details from the server. If available, open from local data.</div>';
                    const delBtn2 = document.getElementById('deleteEventBtn');
                    if (delBtn2) delBtn2.style.display = 'none';
                }
            };
            // Smart open: try server by id; on failure, fall back to local object
            const openDetailsModalSmart = async (candidate) => {
                if (candidate && candidate.id) {
                    await openDetailsModal(candidate.id);
                    const body = document.getElementById('eventDetailsBody');
                    if (body && body.textContent && body.textContent.includes('Unable to load full details')) {
                        openDetailsModalFromData(candidate);
                    }
                } else {
                    openDetailsModalFromData(candidate || {});
                }
            };
            // Fallback: show modal from existing data object (no server fetch)
            const openDetailsModalFromData = (itm) => {
                ensureDetailsModal();
                const modal = document.getElementById('eventDetailsModal');
                const body = document.getElementById('eventDetailsBody');
                const delBtn = document.getElementById('deleteEventBtn');
                modal.classList.remove('hidden'); modal.classList.add('flex');
                const placeholderImage = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDAwIiBoZWlnaHQ9IjIwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZGRkIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGZvbnQtZmFtaWx5PSJBcmlhbCwgc2Fucy1zZXJpZiIgZm9udC1zaXplPSIxOCIgZmlsbD0iIzk5OSIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZHk9Ii4zZW0iPk5vIEltYWdlPC90ZXh0Pjwvc3ZnPg==';
                const eventImageUrl = itm.imageUrl || itm.thumbnail_url || placeholderImage;
                body.innerHTML = `
                      <div class="mb-4">
                        <img src="${safeUrl(eventImageUrl)}" class="w-full h-48 object-cover rounded-lg shadow-sm" alt="Event image" onerror="if(this.src !== '${placeholderImage}') { this.src='${placeholderImage}'; } else { this.style.display='none'; const fallback = this.nextElementSibling; if(fallback) fallback.style.display='flex'; }"/>
                        <div class="w-full h-48 bg-gray-200 dark:bg-gray-700 rounded-lg shadow-sm flex items-center justify-center hidden">
                          <span class="text-gray-400 dark:text-gray-500 text-sm">No Image Available</span>
                        </div>
                      </div>
                      <div class="mb-4">
                        <h4 class="text-xl font-bold text-text-light dark:text-text-dark mb-1">${escapeHtml(String(itm.title || '').toUpperCase())}</h4>
                        <p class="text-sm text-text-muted-light dark:text-text-muted-dark flex items-center gap-1"><span class="material-symbols-outlined text-sm">location_on</span> ${escapeHtml(itm.location || 'No location specified')}</p>
                      </div>
                      <div class="mb-4">
                        <p class="text-sm text-text-light dark:text-text-dark whitespace-pre-wrap">${escapeHtml(itm.description || 'No description provided.')}</p>
                      </div>
                      <div class="grid grid-cols-2 gap-4 text-sm border-t border-border-light dark:border-border-dark pt-4">
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Time</span><p class="font-medium text-text-light dark:text-text-dark">${escapeHtml(itm.timeRange || '')}</p></div>
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Date</span><p class="font-medium text-text-light dark:text-text-dark">${itm.date ? new Date(itm.date).toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) : ''}</p></div>
                        <div><span class="block text-xs text-text-muted-light dark:text-text-muted-dark">Status</span><p class="font-medium text-text-light dark:text-text-dark capitalize">${escapeHtml(itm.status || 'Planned')}</p></div>
                      </div>
                      ${itm.document_path ? `<div class="mt-4 p-3 bg-gray-50 dark:bg-white/5 rounded-lg border border-border-light dark:border-border-dark flex items-center gap-3">
                        <span class="material-symbols-outlined text-primary">description</span>
                        <div>
                            <p class="text-xs text-text-muted-light dark:text-text-muted-dark">Attachment</p>
                            <a href="${safeUrl(itm.document_path)}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-primary hover:underline">View Attached Document</a>
                        </div>
                      </div>` : ''}`;
                if (delBtn) {
                    // Always allow local deletion here; hide only if no local data
                    delBtn.style.display = '';
                    delBtn.onclick = async () => {
                        const ok = await showConfirm('Remove this event from the page?', 'Remove Event', 'Remove', 'Cancel');
                        if (!ok) return;
                        removeEventLocally(itm || {});
                        closeDetailsModal();
                    };
                }
            };
            const closeDetailsModal = () => {
                const modal = document.getElementById('eventDetailsModal');
                if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
            };

            // Escape / backdrop click close the page's modals (top-most first)
            const isShown = (el) => el && !el.classList.contains('hidden');
            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Escape') return;
                if (document.querySelector('.flatpickr-calendar.open')) return; // let flatpickr close itself first
                const details = document.getElementById('eventDetailsModal');
                const reminder = document.getElementById('reminderModal');
                const addModal = document.getElementById('addEventModal');
                if (isShown(details)) closeDetailsModal();
                else if (isShown(reminder)) closeReminderModal();
                else if (isShown(addModal)) closeModal();
            });
            ['addEventModal', 'reminderModal'].forEach((id) => {
                const el = document.getElementById(id);
                if (!el) return;
                el.addEventListener('mousedown', (e) => {
                    if (e.target !== el) return;
                    if (id === 'addEventModal') closeModal(); else closeReminderModal();
                });
            });

            // Daily refresh at midnight local
            const scheduleRefresh = () => {
                const now = new Date();
                const midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1, 0,0,1);
                setTimeout(()=>{ scheduleRefresh(); }, midnight - now);
            };
            scheduleRefresh();

            // Time range popover logic
            const timeBtn = document.getElementById('evTimeRangeBtn');
            const timePopover = document.getElementById('timeRangePopover');
            const timeOptions = document.getElementById('timeOptions');
            const tabStart = document.getElementById('timeTabStart');
            const tabEnd = document.getElementById('timeTabEnd');
            const timeText = document.getElementById('evTimeRangeText');
            let selecting = 'start';
            let startVal = '';
            let endVal = '';

            const buildTimes = () => {
                if (!timeOptions) return;
                const items = [];
                const pad = (n) => (n<10? '0'+n : ''+n);
                for (let h = 0; h < 24; h++) {
                    for (let m = 0; m < 60; m += 15) {
                        const dt = new Date(0,0,0,h,m);
                        const label = dt.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
                        items.push(label);
                    }
                }
                timeOptions.innerHTML = items.map(t => `<button class="w-full text-left px-3 py-2 hover:bg-gray-100 dark:hover:bg-white/10 rounded-md">${t}</button>`).join('');
                Array.from(timeOptions.children).forEach(btn => {
                    btn.addEventListener('click', () => {
                        const val = btn.textContent.trim();
                        if (selecting === 'start') {
                            startVal = val;
                            selecting = 'end';
                            tabStart.classList.remove('bg-primary/10','text-primary');
                            tabEnd.classList.add('bg-primary/10','text-primary');
                        } else {
                            endVal = val;
                            selecting = 'start';
                            tabEnd.classList.remove('bg-primary/10','text-primary');
                            tabStart.classList.add('bg-primary/10','text-primary');
                            timePopover.classList.add('hidden');
                        }
                        timeText.textContent = `${startVal || '--:-- --'} - ${endVal || '--:-- --'}`;
                    });
                });
            };
            if (timeBtn) {
                timeBtn.addEventListener('click', () => {
                    if (!timePopover) return;
                    timePopover.classList.toggle('hidden');
                    if (!timeOptions.innerHTML) buildTimes();
                });
            }
            tabStart && tabStart.addEventListener('click', () => {
                selecting = 'start';
                tabStart.classList.add('bg-primary/10','text-primary');
                tabEnd.classList.remove('bg-primary/10','text-primary');
            });
            tabEnd && tabEnd.addEventListener('click', () => {
                selecting = 'end';
                tabEnd.classList.add('bg-primary/10','text-primary');
                tabStart.classList.remove('bg-primary/10','text-primary');
            });
            document.addEventListener('click', (e) => {
                if (!timePopover || !timeBtn) return;
                const container = document.getElementById('timeRangeContainer');
                if (container && !container.contains(e.target)) {
                    timePopover.classList.add('hidden');
                }
            });

            // Location Autocomplete for Location Field (using fallback suggestions only)
            const locationInput = document.getElementById('evLocation');
            const locationSuggestions = document.getElementById('locationSuggestions');
            const suggestionsList = document.getElementById('suggestionsList');

            const showLocationSuggestions = (query) => {
                if (!query.trim() || query.length < 2) {
                    locationSuggestions.classList.add('hidden');
                    return;
                }

                // Show fallback suggestions only
                showFallbackSuggestions(query);
            };

            const showFallbackSuggestions = (query) => {
                
                // STRICT ILOILO-ONLY LOCATIONS - No other provinces or cities
                const commonLocations = [
                    // Iloilo City and Province - Main Areas
                    'Iloilo City, Philippines', 'Central Philippine University, Iloilo City, Philippines', 'University of the Philippines Visayas, Iloilo City, Philippines',
                    'West Visayas State University, Iloilo City, Philippines', 'University of San Agustin, Iloilo City, Philippines',
                    'St. Paul University Iloilo, Iloilo City, Philippines', 'Iloilo Science and Technology University, Iloilo City, Philippines',
                    
                    // Iloilo City Districts and Barangays
                    'Mandurriao, Iloilo City, Philippines', 'Molo, Iloilo City, Philippines', 'Jaro, Iloilo City, Philippines',
                    'La Paz, Iloilo City, Philippines', 'Lapuz, Iloilo City, Philippines', 'Arevalo, Iloilo City, Philippines',
                    'City Proper, Iloilo City, Philippines', 'Villa Arevalo, Iloilo City, Philippines',
                    
                    // Iloilo Province Municipalities
                    'Miagao, Iloilo, Philippines', 'San Joaquin, Iloilo, Philippines', 'Guimbal, Iloilo, Philippines',
                    'Tigbauan, Iloilo, Philippines', 'Oton, Iloilo, Philippines', 'Pavia, Iloilo, Philippines',
                    'Santa Barbara, Iloilo, Philippines', 'New Lucena, Iloilo, Philippines', 'Zarraga, Iloilo, Philippines',
                    'Leganes, Iloilo, Philippines', 'Dumangas, Iloilo, Philippines', 'Barotac Nuevo, Iloilo, Philippines',
                    'Barotac Viejo, Iloilo, Philippines', 'Anilao, Iloilo, Philippines', 'Banate, Iloilo, Philippines',
                    'Bingawan, Iloilo, Philippines', 'Cabatuan, Iloilo, Philippines', 'Calinog, Iloilo, Philippines',
                    'Carles, Iloilo, Philippines', 'Concepcion, Iloilo, Philippines', 'Dingle, Iloilo, Philippines',
                    'Dueñas, Iloilo, Philippines', 'Estancia, Iloilo, Philippines',
                    'Igbaras, Iloilo, Philippines', 'Janiuay, Iloilo, Philippines', 'Lambunao, Iloilo, Philippines',
                    'Maasin, Iloilo, Philippines', 'Passi City, Iloilo, Philippines', 'Pototan, Iloilo, Philippines',
                    'San Dionisio, Iloilo, Philippines', 'San Enrique, Iloilo, Philippines', 'San Miguel, Iloilo, Philippines',
                    'San Rafael, Iloilo, Philippines', 'Sara, Iloilo, Philippines', 'Tubungan, Iloilo, Philippines',
                    
                    // Popular Iloilo Landmarks and Places
                    'Iloilo Business Park, Mandurriao, Iloilo City, Philippines', 'SM City Iloilo, Mandurriao, Iloilo City, Philippines',
                    'Robinsons Place Iloilo, La Paz, Iloilo City, Philippines', 'Festive Walk Iloilo, Mandurriao, Iloilo City, Philippines',
                    'Iloilo Convention Center, Mandurriao, Iloilo City, Philippines', 'Iloilo International Airport, Cabatuan, Iloilo, Philippines',
                    'Miagao Church, Miagao, Iloilo, Philippines', 'Jaro Cathedral, Jaro, Iloilo City, Philippines',
                    'Molo Church, Molo, Iloilo City, Philippines', 'Casa Mariquit, Jaro, Iloilo City, Philippines',
                    'Iloilo Museum of Contemporary Art, Mandurriao, Iloilo City, Philippines', 'Plaza Libertad, City Proper, Iloilo City, Philippines',
                    'Esplanade, Iloilo City, Philippines', 'Iloilo River, Iloilo City, Philippines',
                    
                    // Iloilo Universities and Schools
                    'Central Philippine University, Jaro, Iloilo City, Philippines', 'University of the Philippines Visayas, Miagao, Iloilo, Philippines',
                    'West Visayas State University, La Paz, Iloilo City, Philippines', 'University of San Agustin, Jaro, Iloilo City, Philippines',
                    'St. Paul University Iloilo, Jaro, Iloilo City, Philippines', 'Iloilo Science and Technology University, La Paz, Iloilo City, Philippines',
                    'John B. Lacson Foundation Maritime University, Molo, Iloilo City, Philippines', 'Iloilo Doctors College, Mandurriao, Iloilo City, Philippines',
                    'Assumption Iloilo, Jaro, Iloilo City, Philippines', 'Ateneo de Iloilo, Mandurriao, Iloilo City, Philippines',
                    'Colegio de San Jose, Jaro, Iloilo City, Philippines', 'St. Therese MTC Colleges, La Paz, Iloilo City, Philippines',
                    
                    // Iloilo Hospitals and Medical Centers
                    'Iloilo Doctors Hospital, Mandurriao, Iloilo City, Philippines', 'West Visayas State University Medical Center, La Paz, Iloilo City, Philippines',
                    'St. Paul Hospital Iloilo, Jaro, Iloilo City, Philippines', 'Iloilo Mission Hospital, Jaro, Iloilo City, Philippines',
                    'The Medical City Iloilo, Mandurriao, Iloilo City, Philippines', 'QualiMed Hospital Iloilo, Mandurriao, Iloilo City, Philippines',
                    
                    // Iloilo Government Offices
                    'Iloilo Provincial Capitol, Iloilo City, Philippines', 'Iloilo City Hall, City Proper, Iloilo City, Philippines',
                    'Iloilo City Government Center, Mandurriao, Iloilo City, Philippines', 'Department of Trade and Industry Iloilo, Iloilo City, Philippines',
                    'Bureau of Internal Revenue Iloilo, Iloilo City, Philippines', 'Social Security System Iloilo, Iloilo City, Philippines',
                    
                    // Iloilo Shopping and Commercial Areas
                    'Gaisano City Iloilo, La Paz, Iloilo City, Philippines', 'Atrium Mall, Mandurriao, Iloilo City, Philippines',
                    'Plaza Libertad Commercial Complex, City Proper, Iloilo City, Philippines', 'Iloilo Central Market, City Proper, Iloilo City, Philippines',
                    'Iloilo Terminal Market, City Proper, Iloilo City, Philippines', 'Megaworld Iloilo Business Park, Mandurriao, Iloilo City, Philippines'
                ];

                const filtered = commonLocations.filter(location => 
                    location.toLowerCase().includes(query.toLowerCase())
                );

                if (filtered.length > 0) {
                    suggestionsList.innerHTML = '';
                    filtered.slice(0, 8).forEach(location => {
                        const suggestionItem = document.createElement('div');
                        suggestionItem.className = 'flex items-center gap-3 p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-white/10 cursor-pointer transition-colors select-none';
                        suggestionItem.style.pointerEvents = 'auto';
                        suggestionItem.innerHTML = `
                            <span class="material-symbols-outlined text-text-muted-light dark:text-text-muted-dark text-sm">place</span>
                            <div class="flex-1">
                                <p class="text-sm font-medium text-text-light dark:text-text-dark">${escapeHtml(location)}</p>
                                <p class="text-xs text-text-muted-light dark:text-text-muted-dark">Suggested location</p>
                            </div>
                        `;
                        
                        // Add click event with proper event handling
                        suggestionItem.addEventListener('click', (e) => {
                            e.preventDefault();
                            e.stopPropagation();
                            locationInput.value = location;
                            locationInput.setAttribute('data-chosen-location', location);
                            locationSuggestions.classList.add('hidden');
                            // Trigger input event to update any other listeners
                            locationInput.dispatchEvent(new Event('input', { bubbles: true }));
                            setTimeout(() => { locationSuggestions.classList.add('hidden'); locationInput.blur(); }, 0);
                        });
                        
                        // Add mousedown event as backup
                        suggestionItem.addEventListener('mousedown', (e) => {
                            e.preventDefault();
                            e.stopPropagation();
                        });
                        
                        suggestionsList.appendChild(suggestionItem);
                    });
                    locationSuggestions.classList.remove('hidden');
                } else {
                    locationSuggestions.classList.add('hidden');
                }
            };

            // Add event listener to location input
            if (locationInput) {
                let timeoutId;
                locationInput.addEventListener('input', (e) => {
                    clearTimeout(timeoutId);
                    const query = e.target.value.trim();
                    
                    timeoutId = setTimeout(() => {
                        // Do not show suggestions if the value matches the last chosen suggestion exactly
                        const lastChosen = locationInput.getAttribute('data-chosen-location');
                        if (lastChosen && lastChosen === locationInput.value.trim()) {
                            locationSuggestions.classList.add('hidden');
                            return;
                        }
                        showLocationSuggestions(query);
                    }, 300); // Debounce for 300ms
                });

                // Hide suggestions when clicking outside
                document.addEventListener('click', (e) => {
                    if (!locationInput.contains(e.target) && !locationSuggestions.contains(e.target)) {
                        locationSuggestions.classList.add('hidden');
                    }
                });

                // Handle keyboard navigation
                locationInput.addEventListener('keydown', (e) => {
                    const suggestions = suggestionsList.querySelectorAll('div');
                    const activeSuggestion = suggestionsList.querySelector('[data-active="true"]');
                    
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        if (activeSuggestion) {
                            activeSuggestion.classList.remove('bg-primary/10');
                            activeSuggestion.removeAttribute('data-active');
                            const next = activeSuggestion.nextElementSibling;
                            if (next) {
                                next.classList.add('bg-primary/10');
                                next.setAttribute('data-active', 'true');
                            }
                        } else if (suggestions[0]) {
                            suggestions[0].classList.add('bg-primary/10');
                            suggestions[0].setAttribute('data-active', 'true');
                        }
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (activeSuggestion) {
                            activeSuggestion.classList.remove('bg-primary/10');
                            activeSuggestion.removeAttribute('data-active');
                            const prev = activeSuggestion.previousElementSibling;
                            if (prev) {
                                prev.classList.add('bg-primary/10');
                                prev.setAttribute('data-active', 'true');
                            }
                        }
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (activeSuggestion) {
                            activeSuggestion.click();
                        }
                    } else if (e.key === 'Escape') {
                        locationSuggestions.classList.add('hidden');
                    }
                });
            }

            // Calendar Navigation Functionality
            window.currentDate = new Date();
            window.calendarViewMode = 'days'; // 'days', 'months', 'years'
            
            window.monthNames = [
                'January', 'February', 'March', 'April', 'May', 'June',
                'July', 'August', 'September', 'October', 'November', 'December'
            ];

            window.updateCalendarTitle = function() {
                const titleTextElement = document.getElementById('calendarTitleText');
                if (!titleTextElement) return;

                const year = window.currentDate.getFullYear();
                const month = window.monthNames[window.currentDate.getMonth()];
                
                if (window.calendarViewMode === 'days') {
                    titleTextElement.textContent = `${month} ${year}`;
                } else if (window.calendarViewMode === 'months') {
                    titleTextElement.textContent = `${year}`;
                } else if (window.calendarViewMode === 'years') {
                    // Show decade range
                    const startYear = Math.floor(year / 10) * 10;
                    const endYear = startYear + 9;
                    titleTextElement.textContent = `${startYear} - ${endYear}`;
                }
            }

            // Function to populate month/year dropdown
            window.populateMonthYearDropdown = function() {
                const dropdown = document.getElementById('monthYearDropdown');
                if (!dropdown) return;

                dropdown.innerHTML = '';
                const now = new Date();
                const currentYear = now.getFullYear();
                const currentMonth = now.getMonth();
                
                // Use a Set to track added months and avoid duplicates
                const addedMonths = new Set();
                
                // Helper function to add a month option
                const addMonthOption = (year, month) => {
                    const key = `${year}-${month}`;
                    if (addedMonths.has(key)) return; // Skip duplicates
                    addedMonths.add(key);
                    
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'w-full text-left px-4 py-2 text-sm text-text-light dark:text-text-dark hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors';
                    const shortMonth = window.monthNames[month].substring(0, 3);
                    option.textContent = `${shortMonth} ${year}`;
                    option.dataset.year = year;
                    option.dataset.month = month;
                    
                    option.addEventListener('click', () => {
                        window.currentDate.setFullYear(year);
                        window.currentDate.setMonth(month);
                        window.updateCalendarTitle();
                        window.renderCalendar();
                        dropdown.classList.add('hidden');
                    });
                    
                    dropdown.appendChild(option);
                };
                
                // Past 12 months (excluding current month which will be added in future section)
                for (let i = 12; i >= 1; i--) {
                    const pastDate = new Date(currentYear, currentMonth - i, 1);
                    const year = pastDate.getFullYear();
                    const month = pastDate.getMonth();
                    addMonthOption(year, month);
                }
                
                // Current month and all future months (current year from current month, then next 5 years)
                for (let yearOffset = 0; yearOffset <= 5; yearOffset++) {
                    const year = currentYear + yearOffset;
                    const startMonth = yearOffset === 0 ? currentMonth : 0;
                    
                    // Always include all remaining months for each year
                    for (let month = startMonth; month < 12; month++) {
                        addMonthOption(year, month);
                    }
                }
            }

            // Track selected calendar date
            window.selectedCalendarDate = null;

            // Helper to render Months View
            function renderMonthsView(container) {
                container.className = 'grid grid-cols-3 gap-2 text-center text-sm p-2';
                const currentMonth = window.currentDate.getMonth();
                
                window.monthNames.forEach((name, index) => {
                    const el = document.createElement('div');
                    const isCurrent = index === currentMonth;
                    el.className = `p-4 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-white/5 transition-colors ${isCurrent ? 'bg-primary/10 text-primary font-bold' : 'text-text-light dark:text-text-dark'}`;
                    el.textContent = name.substring(0, 3);
                    el.addEventListener('click', () => {
                        window.currentDate.setMonth(index);
                        window.calendarViewMode = 'days';
                        window.updateCalendarTitle();
                        window.renderCalendar();
                    });
                    container.appendChild(el);
                });
            }

            // Helper to render Years View
            function renderYearsView(container) {
                container.className = 'grid grid-cols-3 gap-2 text-center text-sm p-2';
                const currentYear = window.currentDate.getFullYear();
                const startYear = Math.floor(currentYear / 10) * 10;
                
                // Show 12 years: startYear - 1 to startYear + 10
                for (let i = -1; i <= 10; i++) {
                    const year = startYear + i;
                    const el = document.createElement('div');
                    const isCurrent = year === currentYear;
                    const isOut = i === -1 || i === 10;
                    
                    el.className = `p-4 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-white/5 transition-colors ${isCurrent ? 'bg-primary/10 text-primary font-bold' : 'text-text-light dark:text-text-dark'} ${isOut ? 'text-gray-400' : ''}`;
                    el.textContent = year;
                    el.addEventListener('click', (e) => {
                        e.stopPropagation();
                        window.currentDate.setFullYear(year);
                        window.calendarViewMode = 'months';
                        window.updateCalendarTitle();
                        window.renderCalendar();
                    });
                    container.appendChild(el);
                }
            }

            // Helper to render Days View
            function renderDaysView(container) {
                container.className = 'grid grid-cols-7 text-center text-xs text-text-muted-light dark:text-text-muted-dark';
                
                // Headers (S M T W T F S)
                const days = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];
                days.forEach(d => {
                    const el = document.createElement('div');
                    el.className = 'py-2 font-semibold';
                    el.textContent = d;
                    container.appendChild(el);
                });

                const year = window.currentDate.getFullYear();
                const month = window.currentDate.getMonth();
                const firstDay = new Date(year, month, 1);
                const daysInMonth = new Date(year, month + 1, 0).getDate();
                const startDay = firstDay.getDay();

                // Function to render a single day cell
                const renderDayCell = (dateObj, isCurrentMonth) => {
                    const dayElement = document.createElement('div');
                    dayElement.className = 'py-2 relative cursor-pointer';
                    
                    const y = dateObj.getFullYear();
                    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
                    const d = String(dateObj.getDate()).padStart(2, '0');
                    const dateString = `${y}-${m}-${d}`;
                    
                    // Check if today
                    const isTodayBool = isCurrentDay(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
                    
                    const isSelected = window.selectedCalendarDate === dateString;
                    const hasEvent = checkForEvents(y, dateObj.getMonth(), dateObj.getDate());

                    // Base classes for the number circle
                    let spanClasses = 'inline-flex items-center justify-center w-6 h-6 mx-auto font-medium rounded-full transition-colors';
                    
                    if (isTodayBool) {
                        spanClasses += ' text-white bg-primary';
                    } else if (isSelected) {
                        spanClasses += ' text-white bg-primary/70';
                    } else {
                        // Text color
                        if (isCurrentMonth) {
                            spanClasses += ' text-text-light dark:text-text-dark hover:bg-gray-100 dark:hover:bg-white/10';
                        } else {
                            spanClasses += ' text-gray-400 dark:text-gray-600 hover:bg-gray-100 dark:hover:bg-white/5';
                        }
                    }

                    // Content HTML
                    let contentHTML = `<span class="${spanClasses}">${dateObj.getDate()}</span>`;
                    
                    if (hasEvent) {
                        dayElement.innerHTML = `
                            <div class="relative inline-block w-full text-center">
                                ${contentHTML}
                                <div class="absolute top-0 right-0 w-1.5 h-1.5 bg-primary rounded-full transform translate-x-0.5 -translate-y-0.5 border-0 outline-none" style="border-radius: 50%; min-width: 6px; min-height: 6px; max-width: 6px; max-height: 6px;"></div>
                            </div>
                        `;
                    } else {
                        dayElement.innerHTML = contentHTML;
                    }

                    dayElement.addEventListener('click', () => {
                        selectCalendarDate(dateString);
                    });
                    
                    container.appendChild(dayElement);
                };

                // Prev Month Days
                for (let i = 0; i < startDay; i++) {
                    const d = new Date(year, month, -startDay + i + 1);
                    renderDayCell(d, false);
                }

                // Current Month Days
                for (let i = 1; i <= daysInMonth; i++) {
                    const d = new Date(year, month, i);
                    renderDayCell(d, true);
                }

                // Next Month Days
                const remainingCells = 42 - (startDay + daysInMonth);
                for (let i = 1; i <= remainingCells; i++) {
                    const d = new Date(year, month + 1, i);
                    renderDayCell(d, false);
                }
            }

            window.renderCalendar = function() {
                const container = document.getElementById('calendarGrid');
                if (!container) {
                    console.error('❌ calendarGrid element not found in renderCalendar!');
                    return;
                }
                
                // Clear container content
                container.innerHTML = '';
                
                if (window.calendarViewMode === 'months') {
                    renderMonthsView(container);
                } else if (window.calendarViewMode === 'years') {
                    renderYearsView(container);
                } else {
                    renderDaysView(container);
                }
            }

            function checkForEvents(year, month, day) {
                // Check if this date has any scheduled events from database (single source of truth)
                // Use in-memory events from database, not localStorage
                const savedEvents = window.currentEvents || [];
                
                // Build local date string to avoid timezone shifts
                const y = String(year);
                const m = String(month + 1).padStart(2, '0');
                const d = String(day).padStart(2, '0');
                const dateString = `${y}-${m}-${d}`;
                
                // Check if there are events on this date (past, present, or future)
                const eventsOnDate = savedEvents.filter(event => event.date === dateString);
                const hasEvents = eventsOnDate.length > 0;
                
                // Debug logging - only show if there are actually events
                if (hasEvents) {
                }
                
                return hasEvents;
            }

            function isCurrentDay(year, month, day) {
                // Check if this date is today
                // Normalize both dates to midnight to avoid timezone/time-of-day issues
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                
                const checkDate = new Date(year, month, day);
                checkDate.setHours(0, 0, 0, 0);
                
                // Compare the normalized dates
                return today.getTime() === checkDate.getTime();
            }


            // Event listeners for navigation buttons
            const prevBtn = document.getElementById('prevMonth');
            const nextBtn = document.getElementById('nextMonth');
            
            if (prevBtn) {
                prevBtn.addEventListener('click', () => {
                    if (window.calendarViewMode === 'months') {
                        window.currentDate.setFullYear(window.currentDate.getFullYear() - 1);
                    } else if (window.calendarViewMode === 'years') {
                        window.currentDate.setFullYear(window.currentDate.getFullYear() - 10);
                    } else {
                        window.currentDate.setMonth(window.currentDate.getMonth() - 1);
                    }
                    window.updateCalendarTitle();
                    window.renderCalendar();
                });
            }

            if (nextBtn) {
                nextBtn.addEventListener('click', () => {
                    if (window.calendarViewMode === 'months') {
                        window.currentDate.setFullYear(window.currentDate.getFullYear() + 1);
                    } else if (window.calendarViewMode === 'years') {
                        window.currentDate.setFullYear(window.currentDate.getFullYear() + 10);
                    } else {
                        window.currentDate.setMonth(window.currentDate.getMonth() + 1);
                    }
                    window.updateCalendarTitle();
                    window.renderCalendar();
                });
            }

            // Initialize calendar when DOM is ready
            function initializeCalendarOnReady() {
                // Check if DOM is ready
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initializeCalendarOnReady);
                    return;
                }
                
                // Wait a bit to ensure calendar functions are defined
                setTimeout(() => {
                    // Initialize calendar variables if not already set
                    if (!window.currentDate) {
                        window.currentDate = new Date();
                    }
                    if (!window.monthNames) {
                        window.monthNames = [
                            'January', 'February', 'March', 'April', 'May', 'June',
                            'July', 'August', 'September', 'October', 'November', 'December'
                        ];
                    }
                    
                    // DOM is ready, initialize calendar
                    const calendarTitleText = document.getElementById('calendarTitleText');
                    if (calendarTitleText) {
                        // Update title if still showing "Loading..."
                        if (calendarTitleText.textContent === 'Loading...') {
                            if (typeof window.updateCalendarTitle === 'function') {
                                window.updateCalendarTitle();
                            } else {
                                // Fallback: set title directly
                                const now = new Date();
                                const month = window.monthNames ? window.monthNames[now.getMonth()] : now.toLocaleString('default', { month: 'long' });
                                const year = now.getFullYear();
                                const shortMonth = month.substring(0, 3);
                                calendarTitleText.textContent = `${shortMonth} ${year}`;
                            }
                        }
                    }
                    
                    // Render calendar - CRITICAL: Must be called to show date cells
                    if (typeof window.renderCalendar === 'function') {
                        try {
                            window.renderCalendar();
                        } catch (error) {
                            console.error('❌ Error rendering calendar:', error);
                        }
                    } else {
                        console.error('❌ window.renderCalendar function not found!');
                    }
                    
                    // Populate dropdown
                    if (typeof window.populateMonthYearDropdown === 'function') {
                        window.populateMonthYearDropdown();
                    }
                    
                    // Set today as the initial selected date
                    const today = new Date();
                    const todayString = formatLocalDate(today); // Use local time, not UTC
                    window.selectedCalendarDate = todayString;
                    
                    // Ensure events table is rendered (even if empty)
                    const tableBody = document.getElementById('eventsTableBody');
                    if (tableBody && (!tableBody.innerHTML || tableBody.innerHTML.trim() === '')) {
                        // If table is empty, render empty state
                        if (typeof renderEventsTable === 'function') {
                            renderEventsTable([]);
                        }
                    }
                }, 100); // Increased delay to ensure all functions are defined
            }
            
            // Start initialization
            initializeCalendarOnReady();
            
            // Also add immediate fallback that runs right away
            (function() {
                // This runs immediately when script loads
                function forceUpdateTitleAndRender() {
                    const titleEl = document.getElementById('calendarTitleText');
                    if (titleEl && titleEl.textContent === 'Loading...') {
                        const now = new Date();
                        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                        const month = months[now.getMonth()];
                        const year = now.getFullYear();
                        titleEl.textContent = `${month} ${year}`;
                    }
                    
                    // Force render calendar if function exists
                    if (typeof window.renderCalendar === 'function') {
                        if (!window.currentDate) {
                            window.currentDate = new Date();
                        }
                        try {
                            window.renderCalendar();
                        } catch (e) {
                            console.error('❌ Error in force render:', e);
                        }
                    }
                }
                
                // Try immediately if DOM is ready
                if (document.readyState !== 'loading') {
                    setTimeout(forceUpdateTitleAndRender, 300);
                } else {
                    document.addEventListener('DOMContentLoaded', function() {
                        setTimeout(forceUpdateTitleAndRender, 300);
                    });
                }
                
                // Final fallback after 1 second
                setTimeout(forceUpdateTitleAndRender, 1000);
                // Another fallback after 2 seconds
                setTimeout(forceUpdateTitleAndRender, 2000);
            })();
            
            // CRITICAL: Force render calendar after a delay to ensure everything is loaded
            setTimeout(function() {
                if (typeof window.renderCalendar === 'function') {
                    if (!window.currentDate) {
                        window.currentDate = new Date();
                    }
                    try {
                        window.renderCalendar();
                    } catch (e) {
                        console.error('❌ Error in final fallback render:', e);
                    }
                } else {
                    console.error('❌ window.renderCalendar not available in final fallback');
                }
                
                // Also ensure events table is rendered
                const tableBody = document.getElementById('eventsTableBody');
                if (tableBody) {
                    const hasRows = tableBody.querySelectorAll('tr').length > 0;
                    if (!hasRows && typeof renderEventsTable === 'function') {
                        renderEventsTable([]);
                    }
                }
            }, 1500);

            // Dropdown toggle functionality
            // Calendar Title Click - Switch Views (Day -> Month -> Year)
            const calendarTitleBtn = document.getElementById('calendarTitle');
            const monthYearDropdown = document.getElementById('monthYearDropdown');
            
            // Hide the old dropdown container since we are using in-place navigation
            if (monthYearDropdown) monthYearDropdown.classList.add('hidden');

            if (calendarTitleBtn) {
                // Clone button to remove old listeners if any, or just add new one and rely on e.stopPropagation logic?
                // Better to replace the listener logic.
                
                // We'll use a new listener that handles the view switching
                // Note: If there are existing listeners, they might still run. 
                // But since we are editing the source file, we are REPLACING the old listener block.
                
                calendarTitleBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    
                    if (window.calendarViewMode === 'days') {
                        window.calendarViewMode = 'months';
                    } else if (window.calendarViewMode === 'months') {
                        window.calendarViewMode = 'years';
                    } 
                    // If years, stay on years (or switch to decades if we implemented that)
                    
                    window.updateCalendarTitle();
                    window.renderCalendar();
                });
            }
        });

        // Also initialize calendar when page loads (backup)
        window.addEventListener('load', () => {
            if (typeof window.updateCalendarTitle === 'function' && typeof window.renderCalendar === 'function') {
                window.updateCalendarTitle();
                window.renderCalendar();
            }
        });
    </script>

<script>
const API_BASE = 'api/events.php';
const AUTH_TOKEN = <?php echo json_encode((string) $token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

window.createEvent = async function(eventData) {
    try {
        const response = await fetch(API_BASE + '?action=create', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + AUTH_TOKEN,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(eventData)
        });

        const result = await response.json();

        if (result.success) {
            showToast('Event created successfully!', 'success');
            if (typeof loadEvents === 'function') loadEvents();
            return true;
        } else {
            showToast('Error: ' + (result.error || 'Event creation failed'), 'error');
            return false;
        }
    } catch (error) {
        showToast('Error: ' + error.message, 'error');
        return false;
    }
};

window.loadEvents = async function() {
    try {
        const response = await fetch(API_BASE + '?action=list', {
            method: 'GET',
            headers: {
                'Authorization': 'Bearer ' + AUTH_TOKEN
            }
        });

        const result = await response.json();

        if (result.success && result.events) {
            renderEvents(result.events);
            return result.events;
        }
    } catch (error) {
        console.error('Load events error:', error);
    }
};

window.deleteEvent = async function(eventId) {
    if (!eventId) {
        showToast('Error: Event ID is missing', 'error');
        return;
    }
    
    const confirmed = await showConfirm('Are you sure you want to delete this event?', 'Delete Event', 'Delete', 'Cancel');
    if (!confirmed) return;

    
    try {
        const response = await fetch(`api/events.php?id=${encodeURIComponent(eventId)}`, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json'
            }
        });

        const responseText = await response.text();
        
        let result;
        try {
            result = JSON.parse(responseText);
            } catch (e) {
                console.error('Failed to parse JSON response:', e);
                showToast('Error: Server returned invalid response. Check console for details.', 'error');
                return;
            }
        

        if (result.success) {
            showToast('Event deleted successfully', 'success');
            
            // Reload directly from database (single source of truth)
            // No localStorage manipulation - database is authoritative
            if (typeof loadEvents === 'function') {
                await loadEvents();
            } else if (typeof loadEventsFromDatabase === 'function') {
                await loadEventsFromDatabase();
            } else {
                // Fallback: reload page
                window.location.reload();
            }
        } else {
            const errorMsg = result.error || result.message || 'Delete failed';
            console.error('Delete failed:', errorMsg);
            showToast('Error: ' + errorMsg, 'error');
        }
    } catch (error) {
        console.error('Error deleting event:', error);
        showToast('Error: ' + error.message, 'error');
    }
};

window.updateEvent = async function(eventId, eventData) {
    try {
        const response = await fetch(API_BASE + '?action=update&id=' + eventId, {
            method: 'PUT',
            headers: {
                'Authorization': 'Bearer ' + AUTH_TOKEN,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(eventData)
        });

        const result = await response.json();

        if (result.success) {
            showToast('Event updated successfully', 'success');
            if (typeof loadEvents === 'function') loadEvents();
            return true;
        } else {
            showToast('Error: ' + (result.error || 'Update failed'), 'error');
            return false;
        }
    } catch (error) {
        showToast('Error: ' + error.message, 'error');
        return false;
    }
};

// Event delegation for admin event management buttons
document.addEventListener('click', async function(e) {
    const target = e.target.closest('button');
    if (!target) return;

    // Update Event
    if (target.classList.contains('update-event-btn')) {
        const eventId = target.dataset.eventId;
        if (typeof window.openEditEventModal === 'function') {
            window.openEditEventModal(eventId);
        }
    }

    // Cancel Event (update status to cancelled)
    if (target.classList.contains('cancel-event-btn')) {
        const eventId = target.dataset.eventId;
        const confirmed = await showConfirm('Are you sure you want to cancel this event?', 'Cancel Event', 'Cancel Event', 'No');
        if (!confirmed) return;

        try {
            const response = await fetch(`api/events.php?id=${eventId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ status: 'cancelled' })
            });

            const result = await response.json();
            if (result.success) {
                showToast('Event cancelled successfully', 'success');
                if (typeof loadEventsFromDatabase === 'function') {
                    await loadEventsFromDatabase();
                }
            } else {
                showToast('Error: ' + (result.error || 'Failed to cancel event'), 'error');
            }
        } catch (error) {
            showToast('Error cancelling event: ' + error.message, 'error');
        }
    }

    // Delete Event
    if (target.classList.contains('delete-event-btn')) {
        const eventId = target.dataset.eventId;
        if (!eventId) {
            showToast('Error: Event ID is missing', 'error');
            return;
        }
        
        const confirmed = await showConfirm('Are you sure you want to permanently delete this event?', 'Delete Event', 'Delete', 'Cancel');
        if (!confirmed) return;

        
        try {
            const response = await fetch(`api/events.php?id=${encodeURIComponent(eventId)}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json'
                }
            });

            const responseText = await response.text();
            
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (e) {
                console.error('Failed to parse JSON response:', e);
                showToast('Error: Server returned invalid response. Check console for details.', 'error');
                return;
            }
            
            
            if (result.success) {
                showToast('Event deleted successfully', 'success');
                
                // Reload directly from database (single source of truth)
                // No localStorage manipulation - database is authoritative
                if (typeof loadEventsFromDatabase === 'function') {
                    await loadEventsFromDatabase();
                } else {
                    // Fallback: reload page if function doesn't exist
                    window.location.reload();
                }
            } else {
                const errorMsg = result.error || result.message || 'Failed to delete event';
                console.error('Delete failed:', errorMsg);
                showToast('Error: ' + errorMsg, 'error');
            }
        } catch (error) {
            console.error('Error deleting event:', error);
            showToast('Error deleting event: ' + error.message, 'error');
        }
    }
});
</script>
    <!-- Award Analysis Results Container -->
    <div id="award-analysis-results" class="award-analysis-results-container" style="display: none;"></div>

    <!-- Filter and Sort Functionality (DOM-based, similar to MOU/MOA) -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const filterBtn = document.getElementById('eventFilterBtn');
            const filterDropdown = document.getElementById('eventFilterDropdown');
            const sortBtn = document.getElementById('eventSortBtn');
            const sortDropdown = document.getElementById('eventSortDropdown');
            const filterOptions = document.querySelectorAll('.event-filter-option');
            const sortOptions = document.querySelectorAll('.event-sort-option');
            const clearFilterBtn = document.getElementById('eventClearFilter');
            const clearSortBtn = document.getElementById('eventClearSort');
            const locationFilter = document.getElementById('eventLocationFilter');
            const dateFromFilter = document.getElementById('eventDateFromFilter');
            const dateToFilter = document.getElementById('eventDateToFilter');
            const filterText = document.getElementById('eventFilterText');
            const tableBody = document.getElementById('eventsTableBody');

            if (!filterBtn || !filterDropdown || !sortBtn || !sortDropdown || !tableBody) {
                console.warn('Event filter/sort elements not found – filter UI disabled.');
                return;
            }

            // Current filter & sort state
            let currentFilter = {
                status: 'all',
                location: '',
                dateFrom: '',
                dateTo: ''
            };

            let currentSort = {
                field: 'date',
                direction: 'desc'
            };

            function parseDate(text) {
                if (!text) return null;
                const d = new Date(text);
                return isNaN(d.getTime()) ? null : d;
            }

            function applyFiltersAndSort() {
                const rows = Array.from(tableBody.querySelectorAll('tr'));

                // Filter rows
                const filteredRows = rows.filter(row => {
                    const cells = row.querySelectorAll('td');
                    if (cells.length < 5) return true; // keep header/empty rows

                    const nameCell = cells[0];
                    const dateCell = cells[1];
                    const timeCell = cells[2];
                    const locationCell = cells[3];
                    const statusCell = cells[4];

                    const dateText = (dateCell.textContent || '').trim();
                    const locationText = (locationCell.textContent || '').toLowerCase();
                    const statusText = (statusCell.textContent || statusCell.innerText || '').toLowerCase();

                    // Status (Upcoming/Today/Completed)
                    if (currentFilter.status !== 'all') {
                        if (!statusText.includes(currentFilter.status.toLowerCase())) {
                            return false;
                        }
                    }

                    // Location filter
                    if (currentFilter.location) {
                        if (!locationText.includes(currentFilter.location.toLowerCase())) {
                            return false;
                        }
                    }

                    // Date range filter
                    const rowDate = parseDate(dateText);
                    if (rowDate) {
                        if (currentFilter.dateFrom) {
                            const from = parseDate(currentFilter.dateFrom);
                            if (from && rowDate < from) return false;
                        }
                        if (currentFilter.dateTo) {
                            const to = parseDate(currentFilter.dateTo);
                            if (to && rowDate > to) return false;
                        }
                    }

                    return true;
                });

                // Sort rows
                filteredRows.sort((a, b) => {
                    const aCells = a.querySelectorAll('td');
                    const bCells = b.querySelectorAll('td');
                    if (aCells.length < 5 || bCells.length < 5) return 0;

                    let aVal = '';
                    let bVal = '';

                    switch (currentSort.field) {
                        case 'title':
                            aVal = (aCells[0].textContent || '').toLowerCase();
                            bVal = (bCells[0].textContent || '').toLowerCase();
                            return currentSort.direction === 'asc'
                                ? aVal.localeCompare(bVal)
                                : bVal.localeCompare(aVal);
                        case 'location':
                            aVal = (aCells[3].textContent || '').toLowerCase();
                            bVal = (bCells[3].textContent || '').toLowerCase();
                            return currentSort.direction === 'asc'
                                ? aVal.localeCompare(bVal)
                                : bVal.localeCompare(aVal);
                        case 'status':
                            aVal = (aCells[4].textContent || aCells[4].innerText || '').toLowerCase();
                            bVal = (bCells[4].textContent || bCells[4].innerText || '').toLowerCase();
                            return currentSort.direction === 'asc'
                                ? aVal.localeCompare(bVal)
                                : bVal.localeCompare(aVal);
                        case 'date':
                        default:
                            const aDate = parseDate((aCells[1].textContent || '').trim()) || new Date(0);
                            const bDate = parseDate((bCells[1].textContent || '').trim()) || new Date(0);
                            return currentSort.direction === 'asc'
                                ? aDate - bDate
                                : bDate - aDate;
                    }
                });

                // Clear body and append filtered/sorted rows
                tableBody.innerHTML = '';
                filteredRows.forEach(row => tableBody.appendChild(row));

                // Update filter button text badge
                const activeFilters = [];
                if (currentFilter.status !== 'all') activeFilters.push('Status');
                if (currentFilter.location) activeFilters.push('Location');
                if (currentFilter.dateFrom || currentFilter.dateTo) activeFilters.push('Date');
                if (filterText) {
                    filterText.textContent = activeFilters.length > 0
                        ? `Filter (${activeFilters.length})`
                        : 'Filter';
                }
            }

            // Button toggles
            filterBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                e.preventDefault();
                filterDropdown.classList.toggle('hidden');
                if (!filterDropdown.classList.contains('hidden')) {
                    sortDropdown.classList.add('hidden');
                }
            });

            sortBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                e.preventDefault();
                sortDropdown.classList.toggle('hidden');
                if (!sortDropdown.classList.contains('hidden')) {
                    filterDropdown.classList.add('hidden');
                }
            });

            // Close dropdowns when clicking outside
            document.addEventListener('click', function (e) {
                if (!filterBtn.contains(e.target) && !filterDropdown.contains(e.target)) {
                    filterDropdown.classList.add('hidden');
                }
                if (!sortBtn.contains(e.target) && !sortDropdown.contains(e.target)) {
                    sortDropdown.classList.add('hidden');
                }
            });

            // Status filter options
            filterOptions.forEach(option => {
                option.addEventListener('click', function () {
                    const filter = this.dataset.filter;
                    const value = this.dataset.value;
                    if (filter === 'status') {
                        currentFilter.status = value;
                        applyFiltersAndSort();
                        filterDropdown.classList.add('hidden');
                    }
                });
            });

            // Location filter
            if (locationFilter) {
                locationFilter.addEventListener('input', function () {
                    currentFilter.location = this.value.trim();
                    applyFiltersAndSort();
                });
            }

            // Date range filters
            if (dateFromFilter) {
                dateFromFilter.addEventListener('change', function () {
                    currentFilter.dateFrom = this.value;
                    applyFiltersAndSort();
                });
            }

            if (dateToFilter) {
                dateToFilter.addEventListener('change', function () {
                    currentFilter.dateTo = this.value;
                    applyFiltersAndSort();
                });
            }

            // Clear filters
            if (clearFilterBtn) {
                clearFilterBtn.addEventListener('click', function () {
                    currentFilter = {
                        status: 'all',
                        location: '',
                        dateFrom: '',
                        dateTo: ''
                    };
                    if (locationFilter) locationFilter.value = '';
                    if (dateFromFilter) dateFromFilter.value = '';
                    if (dateToFilter) dateToFilter.value = '';
                    applyFiltersAndSort();
                    filterDropdown.classList.add('hidden');
                });
            }

            // Sort options
            sortOptions.forEach(option => {
                option.addEventListener('click', function () {
                    currentSort.field = this.dataset.sort;
                    currentSort.direction = this.dataset.direction;
                    applyFiltersAndSort();
                    sortDropdown.classList.add('hidden');
                });
            });

            // Clear sort
            if (clearSortBtn) {
                clearSortBtn.addEventListener('click', function () {
                    currentSort = { field: 'date', direction: 'desc' };
                    applyFiltersAndSort();
                    sortDropdown.classList.add('hidden');
                });
            }

            // Initial apply
            applyFiltersAndSort();
        });
    </script>
</body></html>




