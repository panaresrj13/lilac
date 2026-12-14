<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit();
}
$lilacBase = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <title>Outstanding International Education Program Award · LILAC</title>
    <?php include __DIR__ . '/../includes/app-head.php'; ?>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'Outstanding International Education Program Award';
$pageSubtitle = 'Central Hub for International Education Program Documents';
$pageIcon = 'school';
$pageIconBg = 'linear-gradient(135deg, #f59e0b, #d97706)';
$pageBackLink = ['href' => '../awards-hub.php', 'label' => 'ICONS 2025 Hub'];
include __DIR__ . '/../includes/app-shell-start.php';
?>

            <div class="p-6">
                <div class="max-w-7xl mx-auto">
                    <div class="mb-8 bg-gradient-to-r from-green-50 to-green-100 dark:from-green-900/20 dark:to-green-800/20 rounded-xl p-6 border border-green-200 dark:border-green-700">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-12 h-12 bg-green-600 rounded-lg flex items-center justify-center">
                                <span class="material-symbols-outlined text-white text-2xl">school</span>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-green-900 dark:text-green-100">Outstanding International Education Program Award</h2>
                                <p class="text-green-700 dark:text-green-300">Recognition for exceptional international education programs and initiatives</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-6">
                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4">
                                <div class="text-2xl font-bold text-gray-900 dark:text-gray-100" id="totalDocuments">0</div>
                                <div class="text-sm text-gray-600 dark:text-gray-400">Total Documents</div>
                            </div>
                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4">
                                <div class="text-2xl font-bold text-green-600 dark:text-green-400" id="eligibleCount">0</div>
                                <div class="text-sm text-gray-600 dark:text-gray-400">Eligible Documents</div>
                            </div>
                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4">
                                <div class="text-2xl font-bold text-blue-600 dark:text-blue-400" id="progressPercentage">0%</div>
                                <div class="text-sm text-gray-600 dark:text-gray-400">Award Progress</div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-card-light dark:bg-card-dark rounded-xl border border-border-light dark:border-border-dark">
                        <div class="p-6 border-b border-border-light dark:border-border-dark">
                            <div class="flex justify-between items-center">
                                <h3 class="text-lg font-bold text-text-light dark:text-text-dark">Related Documents</h3>
                                <div class="flex items-center gap-3">
                                    <input id="searchInput" class="px-3 py-2 text-sm rounded-lg border border-border-light dark:border-border-dark bg-card-light dark:bg-card-dark text-text-light dark:text-text-dark" placeholder="Search documents..." type="text"/>
                                    <select id="statusFilter" class="px-3 py-2 text-sm rounded-lg border border-border-light dark:border-border-dark bg-card-light dark:bg-card-dark text-text-light dark:text-text-dark">
                                        <option value="">All Status</option>
                                        <option value="eligible">Eligible</option>
                                        <option value="partially-eligible">Partially Eligible</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="p-6">
                            <div id="documentsList" class="space-y-4"></div>
                            <div>
                                <div id="loadingState" class="flex items-center justify-center py-12">
                                    <div class="flex items-center gap-3 text-text-muted-light dark:text-text-muted-dark">
                                        <svg class="animate-spin h-5 w-5" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        Loading documents...
                                    </div>
                                </div>
                                <div id="emptyState" class="hidden text-center py-12">
                                    <span class="material-symbols-outlined text-6xl text-text-muted-light dark:text-text-muted-dark mb-4">inbox</span>
                                    <h4 class="text-lg font-semibold text-text-light dark:text-text-dark mb-2">No Documents Found</h4>
                                    <p class="text-text-muted-light dark:text-text-muted-dark">No documents match the Outstanding International Education Program Award criteria.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
<?php include __DIR__ . '/../includes/app-shell-end.php'; ?>

    <script>
        let allDocuments = [];
        let filteredDocuments = [];

        const AWARD_NAME = 'Outstanding International Education Program Award';
        const AWARD_KEYWORDS = [
            'international education', 'international programs', 'student mobility', 
            'study abroad', 'exchange programs', 'international partnerships',
            'global learning', 'cross-border education', 'international curriculum',
            'overseas programs', 'international collaboration'
        ];

        document.addEventListener('DOMContentLoaded', async function() {
            await loadAwardDocuments();
            setupEventListeners();
        });

        async function loadAwardDocuments() {
            try {
                const response = await fetch('../api/awards.php?action=list');
                if (!response.ok) throw new Error('Failed to load award data');
                
                const allAwards = await response.json();
                const detailRequests = new Map((Array.isArray(allAwards) ? allAwards : []).map(a => [a.id, fetch(`../api/awards.php?action=detail&id=${encodeURIComponent(a.id)}`)]));
                const matchingDocuments = [];
                
                for (const award of allAwards) {
                    try {
                        const analysisResponse = await detailRequests.get(award.id);
                        if (analysisResponse.ok) {
                            const detailData = await analysisResponse.json();
                            const analysis = detailData.analysis || {};
                            
                            if (analysis.analysis_results) {
                                try {
                                    const analysisResults = JSON.parse(analysis.analysis_results);
                                    const hasMatch = analysisResults.some(result => 
                                        result.award_name === AWARD_NAME || 
                                        result.category === AWARD_NAME ||
                                        result.award_category === AWARD_NAME ||
                                        AWARD_KEYWORDS.some(keyword => 
                                            (award.title && award.title.toLowerCase().includes(keyword.toLowerCase())) ||
                                            (award.description && award.description.toLowerCase().includes(keyword.toLowerCase())) ||
                                            (result.recommendation && result.recommendation.toLowerCase().includes(keyword.toLowerCase()))
                                        )
                                    );
                                    
                                    if (hasMatch) {
                                        const matchingResult = analysisResults.find(result => 
                                            result.award_name === AWARD_NAME || 
                                            result.category === AWARD_NAME ||
                                            result.award_category === AWARD_NAME
                                        );
                                        
                                        // Only include documents that are eligible or partially eligible
                                        if (matchingResult && matchingResult.status) {
                                            const status = matchingResult.status.toLowerCase();
                                            if (status === 'eligible' || status === 'partially eligible') {
                                                matchingDocuments.push({
                                                    ...award,
                                                    analysis: analysis,
                                                    matchingResult: matchingResult
                                                });
                                            }
                                        }
                                    }
                                } catch (e) {
                                    console.warn('Error parsing analysis results:', e);
                                }
                            }
                        }
                    } catch (error) {
                        console.warn(`Failed to load analysis for award ${award.id}:`, error);
                    }
                }
                
                allDocuments = matchingDocuments;
                filteredDocuments = [...matchingDocuments];
                renderDocuments();
                updateStats();
                
            } catch (error) {
                console.error('Error loading award documents:', error);
                // Hide loading state and show empty state instead of error
                document.getElementById('loadingState').style.display = 'none';
                document.getElementById('emptyState').classList.remove('hidden');
            }
        }

        function renderDocuments() {
            const container = document.getElementById('documentsList');
            const loadingState = document.getElementById('loadingState');
            const emptyState = document.getElementById('emptyState');
            
            loadingState.style.display = 'none';
            
            if (filteredDocuments.length === 0) {
                emptyState.classList.remove('hidden');
                return;
            }
            
            emptyState.classList.add('hidden');
            
            container.innerHTML = filteredDocuments.map(doc => {
                const analysis = doc.analysis || {};
                const matchingResult = doc.matchingResult;
                const status = matchingResult ? matchingResult.status : 'Unknown';
                const statusColor = getStatusColor(status);
                
                return `
                    <div class="border border-border-light dark:border-border-dark rounded-lg p-4 hover:shadow-md transition-shadow">
                        <div class="flex items-start justify-between">
                            <div class="flex-1">
                                <h4 class="font-semibold text-text-light dark:text-text-dark mb-2">${escapeHtml(doc.title || 'Untitled Document')}</h4>
                                <p class="text-sm text-text-muted-light dark:text-text-muted-dark mb-3">${escapeHtml(doc.description || 'No description available')}</p>
                                <div class="flex items-center gap-4 text-xs text-text-muted-light dark:text-text-muted-dark">
                                    <span class="flex items-center gap-1">
                                        <span class="material-symbols-outlined text-base">calendar_today</span>
                                        ${formatDate(doc.created_at)}
                                    </span>
                                    <span class="flex items-center gap-1">
                                        <span class="material-symbols-outlined text-base">person</span>
                                        ${escapeHtml(doc.created_by || 'Unknown')}
                                    </span>
                                    <span class="flex items-center gap-1">
                                        <span class="material-symbols-outlined text-base">description</span>
                                        ${escapeHtml(doc.file_name || 'Unknown file')}
                                    </span>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="px-3 py-1 rounded-full text-xs font-medium ${statusColor}">
                                    ${escapeHtml(status)}
                                </span>
                                <button onclick="viewDocumentDetails(${Number(doc.id) || 0})" class="px-3 py-1 bg-violet-600 text-white text-sm font-semibold rounded-lg hover:bg-violet-700 transition-colors">
                                    View Details
                                </button>
                            </div>
                        </div>
                        ${matchingResult && matchingResult.recommendation ? `
                            <div class="mt-3 p-3 bg-green-50 dark:bg-green-900/20 rounded-lg">
                                <p class="text-sm text-green-700 dark:text-green-300">
                                    <strong>Recommendation:</strong> ${escapeHtml(matchingResult.recommendation)}
                                </p>
                            </div>
                        ` : ''}
                    </div>
                `;
            }).join('');
        }

        function updateStats() {
            document.getElementById('totalDocuments').textContent = allDocuments.length;
            const eligibleCount = allDocuments.filter(doc => {
                const status = doc.matchingResult ? doc.matchingResult.status : 'Unknown';
                return status.toLowerCase() === 'eligible';
            }).length;
            document.getElementById('eligibleCount').textContent = eligibleCount;
            const progressPercentage = allDocuments.length > 0 ? Math.round((eligibleCount / allDocuments.length) * 100) : 0;
            document.getElementById('progressPercentage').textContent = progressPercentage + '%';
        }

        function setupEventListeners() {
            document.getElementById('searchInput').addEventListener('input', filterDocuments);
            document.getElementById('statusFilter').addEventListener('change', filterDocuments);
        }

        function filterDocuments() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const statusFilter = document.getElementById('statusFilter').value;
            
            filteredDocuments = allDocuments.filter(doc => {
                const matchesSearch = !searchTerm || 
                    (doc.title && doc.title.toLowerCase().includes(searchTerm)) ||
                    (doc.description && doc.description.toLowerCase().includes(searchTerm));
                
                const matchesStatus = !statusFilter || 
                    (doc.matchingResult && doc.matchingResult.status.toLowerCase().replace(' ', '-') === statusFilter);
                
                return matchesSearch && matchesStatus;
            });
            
            renderDocuments();
        }

        function getStatusColor(status) {
            switch (status.toLowerCase()) {
                case 'eligible': return 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                case 'partially eligible': return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                case 'not eligible': return 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                default: return 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
            }
        }

        function formatDate(dateString) {
            if (!dateString) return 'Unknown';
            try {
                const date = new Date(dateString);
                return date.toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric'
                });
            } catch (error) {
                return 'Invalid Date';
            }
        }

        function viewDocumentDetails(awardId) {
            window.location.href = '../user-award-detail.php?id=' + encodeURIComponent(awardId);
        }
    </script>
</body>
</html>
