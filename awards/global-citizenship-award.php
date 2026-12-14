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
    <title>Global Citizenship Award · LILAC</title>
    <?php include __DIR__ . '/../includes/app-head.php'; ?>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'Global Citizenship Award';
$pageSubtitle = 'Central Hub for Global Citizenship Award Documents';
$pageIcon = 'public';
$pageIconBg = 'linear-gradient(135deg, #f59e0b, #d97706)';
$pageBackLink = ['href' => '../awards-hub.php', 'label' => 'ICONS 2025 Hub'];
include __DIR__ . '/../includes/app-shell-start.php';
?>

            <div class="p-6">
                <div class="max-w-7xl mx-auto">
                    <!-- Award Overview -->
                    <div class="mb-8 bg-gradient-to-r from-blue-50 to-blue-100 dark:from-blue-900/20 dark:to-blue-800/20 rounded-xl p-6 border border-blue-200 dark:border-blue-700">
                        <div class="flex items-center gap-4 mb-4">
                            <div class="w-12 h-12 bg-blue-600 rounded-lg flex items-center justify-center">
                                <span class="material-symbols-outlined text-white text-2xl">public</span>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-blue-900 dark:text-blue-100">Global Citizenship Award</h2>
                                <p class="text-blue-700 dark:text-blue-300">Recognition for institutions demonstrating exceptional global engagement and citizenship</p>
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

                    <!-- Documents List -->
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
                                <!-- Loading state -->
                                <div id="loadingState" class="flex items-center justify-center py-12">
                                    <div class="flex items-center gap-3 text-text-muted-light dark:text-text-muted-dark">
                                        <svg class="animate-spin h-5 w-5" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        Loading documents...
                                    </div>
                                </div>
                                <!-- Empty state -->
                                <div id="emptyState" class="hidden text-center py-12">
                                    <span class="material-symbols-outlined text-6xl text-text-muted-light dark:text-text-muted-dark mb-4">inbox</span>
                                    <h4 class="text-lg font-semibold text-text-light dark:text-text-dark mb-2">No Documents Found</h4>
                                    <p class="text-text-muted-light dark:text-text-muted-dark">No documents match the Global Citizenship Award criteria.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
<?php include __DIR__ . '/../includes/app-shell-end.php'; ?>

    <!-- Document Details Modal -->
    <div id="documentDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4 hidden">
        <div class="bg-white dark:bg-gray-800 rounded-lg max-w-4xl w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Document Analysis Details</h3>
                    <button onclick="closeDocumentDetailsModal()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>
            </div>
            <div id="documentDetailsContent" class="p-6">
                <!-- Content will be loaded here -->
            </div>
            <div class="p-6 border-t border-gray-200 dark:border-gray-700">
                <div class="flex justify-end gap-3">
                    <button id="checkFileBtn" onclick="checkFile()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                        Check File
                    </button>
                    <button onclick="closeDocumentDetailsModal()" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- File Viewer Modal -->
    <div id="fileViewerModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-[60] p-4 hidden">
        <div class="bg-white dark:bg-gray-800 rounded-lg max-w-4xl w-full max-h-[90vh] overflow-hidden flex flex-col">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div>
                    <h3 id="fileViewerTitle" class="text-lg font-semibold text-gray-900 dark:text-white">View File</h3>
                    <p id="fileViewerSubtitle" class="text-sm text-gray-500 dark:text-gray-400">Document preview</p>
                </div>
                <button onclick="closeFileViewerModal()" class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="flex-1 overflow-hidden p-6">
                <div class="w-full h-full flex items-center justify-center bg-gray-50 dark:bg-gray-900 rounded-lg">
                    <div id="fileViewerContent" class="w-full h-full flex items-center justify-center">
                        <div class="text-center">
                            <span class="material-symbols-outlined text-6xl text-gray-400 dark:text-gray-600 mb-4">description</span>
                            <p class="text-gray-500 dark:text-gray-400">File preview will be displayed here</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="p-6 border-t border-gray-200 dark:border-gray-700 flex justify-between items-center">
                <button id="downloadFile" onclick="downloadCurrentFile()" class="flex items-center gap-2 px-4 py-2 text-sm font-medium text-blue-600 bg-blue-50 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400 dark:hover:bg-blue-900/30 rounded-lg transition-colors">
                    <span class="material-symbols-outlined text-sm">download</span>
                    Download
                </button>
                <button onclick="closeFileViewerModal()" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        // Global variables
        let allDocuments = [];
        let filteredDocuments = [];
        let currentDocumentData = null;
        let currentFileData = null;

        // Award configuration
        const AWARD_NAME = 'Global Citizenship Award';
        const AWARD_KEYWORDS = [
            'global citizenship', 'global engagement', 'intercultural understanding', 
            'community engagement', 'inclusive programs', 'ethical governance', 
            'sustainable impact', 'global leadership', 'international partnership',
            'cross-cultural', 'diversity', 'global awareness'
        ];

        // Load documents on page load
        document.addEventListener('DOMContentLoaded', async function() {
            await loadAwardDocuments();
            setupEventListeners();
        });

        // Load documents that match this award
        async function loadAwardDocuments() {
            try {
                // Load all awards from the API
                const response = await fetch('../api/awards.php?action=list');
                if (!response.ok) {
                    throw new Error('Failed to load award data');
                }
                
                const allAwards = await response.json();
                const detailRequests = new Map((Array.isArray(allAwards) ? allAwards : []).map(a => [a.id, fetch(`../api/awards.php?action=detail&id=${encodeURIComponent(a.id)}`)]));
                
                // Filter documents that match this award
                const matchingDocuments = [];
                
                for (const award of allAwards) {
                    try {
                        // Get analysis data for this award
                        const analysisResponse = await detailRequests.get(award.id);
                        if (analysisResponse.ok) {
                            const detailData = await analysisResponse.json();
                            const analysis = detailData.analysis || {};
                            
                            // Check if analysis results mention this award
                            if (analysis.analysis_results) {
                                try {
                                    const analysisResults = JSON.parse(analysis.analysis_results);
                                    const hasMatch = analysisResults.some(result => 
                                        result.award_name === AWARD_NAME || 
                                        result.category === AWARD_NAME ||
                                        result.award_category === AWARD_NAME ||
                                        // Also check for keyword matches in the document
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

        // Render documents list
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
                            <div class="mt-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
                                <p class="text-sm text-blue-700 dark:text-blue-300">
                                    <strong>Recommendation:</strong> ${escapeHtml(matchingResult.recommendation)}
                                </p>
                            </div>
                        ` : ''}
                    </div>
                `;
            }).join('');
        }

        // Update statistics
        function updateStats() {
            document.getElementById('totalDocuments').textContent = allDocuments.length;
            
            const eligibleCount = allDocuments.filter(doc => {
                const status = doc.matchingResult ? doc.matchingResult.status : 'Unknown';
                return status.toLowerCase() === 'eligible';
            }).length;
            
            document.getElementById('eligibleCount').textContent = eligibleCount;
            
            const progressPercentage = allDocuments.length > 0 ? 
                Math.round((eligibleCount / allDocuments.length) * 100) : 0;
            document.getElementById('progressPercentage').textContent = progressPercentage + '%';
        }

        // Setup event listeners
        function setupEventListeners() {
            document.getElementById('searchInput').addEventListener('input', filterDocuments);
            document.getElementById('statusFilter').addEventListener('change', filterDocuments);
        }

        // Filter documents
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

        // Helper functions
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

        async function viewDocumentDetails(awardId) {
            try {
                // Load detailed document data
                const response = await fetch(`../api/awards.php?action=detail&id=${awardId}`);
                if (!response.ok) {
                    throw new Error('Failed to load document details');
                }
                
                const data = await response.json();
                currentDocumentData = data;
                
                // Populate modal with document details
                populateDocumentDetailsModal(data);
                
                // Show modal
                document.getElementById('documentDetailsModal').classList.remove('hidden');
                
            } catch (error) {
                console.error('Error loading document details:', error);
                alert('Failed to load document details. Please try again.');
            }
        }

        function populateDocumentDetailsModal(data) {
            const modalContent = document.getElementById('documentDetailsContent');
            const award = data.award || {};
            const analysis = data.analysis || {};
            
            // Parse analysis results if available
            let analysisResults = [];
            if (analysis.analysis_results) {
                try {
                    analysisResults = JSON.parse(analysis.analysis_results);
                } catch (e) {
                    console.warn('Failed to parse analysis results:', e);
                }
            }
            
            modalContent.innerHTML = `
                <!-- Basic Information -->
                <div class="bg-gray-50 dark:bg-gray-700/50 rounded-lg p-4 mb-6">
                    <h4 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-blue-600">description</span>
                        Document Information
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Document Title</label>
                            <p class="mt-1 text-sm text-gray-900 dark:text-white">${escapeHtml(award.title || 'Untitled')}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">File Name</label>
                            <p class="mt-1 text-sm text-gray-900 dark:text-white">${escapeHtml(award.file_name || 'Unknown')}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Description</label>
                            <p class="mt-1 text-sm text-gray-900 dark:text-white">${escapeHtml(award.description || 'No description provided')}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Submitted By</label>
                            <p class="mt-1 text-sm text-gray-900 dark:text-white">${escapeHtml(award.created_by || 'Unknown')}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Date Analyzed</label>
                            <p class="mt-1 text-sm text-gray-900 dark:text-white">${formatDate(award.created_at)}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Status</label>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${getStatusBadgeClass(analysis.status || 'Not Analyzed')}">
                                ${escapeHtml(analysis.status || 'Not Analyzed')}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Analysis Results -->
                <div class="bg-gray-50 dark:bg-gray-700/50 rounded-lg p-4">
                    <h4 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-green-600">analytics</span>
                        Analysis Results
                    </h4>
                    ${analysisResults.length > 0 ? `
                        <div class="space-y-4">
                            ${analysisResults.map(result => `
                                <div class="border border-gray-200 dark:border-gray-600 rounded-lg p-4">
                                    <div class="flex items-center justify-between mb-2">
                                        <h5 class="font-medium text-gray-900 dark:text-white">${escapeHtml(result.category || result.award_name || 'Analysis Result')}</h5>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${getScoreBadgeClass(result.score)}">
                                            ${typeof result.score === 'number' && result.score <= 1 ? (result.score * 100).toFixed(1) : Number(result.score || 0).toFixed(1)}%
                                        </span>
                                    </div>
                                    <div class="mb-2">
                                        <div class="flex items-center justify-between text-sm text-gray-600 dark:text-gray-400 mb-1">
                                            <span>Confidence Score</span>
                                            <span>${typeof result.score === 'number' && result.score <= 1 ? (result.score * 100).toFixed(1) : Number(result.score || 0).toFixed(1)}%</span>
                                        </div>
                                        <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                            <div class="bg-primary h-2 rounded-full" style="width: ${Math.min((typeof result.score === 'number' && result.score <= 1 ? (result.score * 100) : Number(result.score || 0)), 100)}%"></div>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${getStatusBadgeClass(result.status)}">
                                            ${escapeHtml(result.status)}
                                        </span>
                                    </div>
                                    ${result.recommendation ? `
                                        <div class="mt-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
                                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Recommendation</label>
                                            <p class="text-sm text-gray-600 dark:text-gray-400">${escapeHtml(result.recommendation)}</p>
                                        </div>
                                    ` : ''}
                                    ${result.checklist ? `
                                        <div class="mt-3">
                                            <details class="group">
                                                <summary class="text-sm cursor-pointer select-none text-primary">Checklist (${result.checklist.criteria_met} of ${result.checklist.total_criteria} met)</summary>
                                                <div class="mt-2 space-y-1">
                                                    ${result.checklist.criteria.map(c => `
                                                        <div class="flex items-start gap-2 text-sm">
                                                            <span class="mt-0.5">${c.met ? '✅' : '⚪'}</span>
                                                            <span class="text-gray-800 dark:text-gray-200">${escapeHtml(c.text)}</span>
                                                        </div>
                                                    `).join('')}
                                                    <div class="text-xs text-gray-500 dark:text-gray-400">${Number(result.checklist.percentage_met || 0).toFixed(2)}% met</div>
                                                </div>
                                            </details>
                                        </div>
                                    ` : ''}
                                </div>
                            `).join('')}
                        </div>
                    ` : `
                        <p class="text-gray-500 dark:text-gray-400 text-center py-4">No analysis results available</p>
                    `}
                </div>
            `;
        }

        function closeDocumentDetailsModal() {
            document.getElementById('documentDetailsModal').classList.add('hidden');
            currentDocumentData = null;
        }

        function checkFile() {
            if (currentDocumentData && currentDocumentData.award && currentDocumentData.award.file_path) {
                // Open file viewer modal instead of direct download
                showFileViewer(currentDocumentData.award.file_path, currentDocumentData.award.file_name);
            } else {
                alert('File path not available for this document.');
            }
        }

        function showFileViewer(filePath, fileName) {
            currentFileData = { path: filePath, name: fileName };
            
            // Update modal title and subtitle
            document.getElementById('fileViewerTitle').textContent = fileName || 'View File';
            document.getElementById('fileViewerSubtitle').textContent = 'Document preview';
            
            // Clear previous content and show loading state
            const fileViewerContent = document.getElementById('fileViewerContent');
            fileViewerContent.innerHTML = `
                <div class="text-center">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                    <p class="text-gray-500 dark:text-gray-400">Loading file...</p>
                </div>
            `;
            
            // Show modal
            document.getElementById('fileViewerModal').classList.remove('hidden');
            
            // Load file content
            setTimeout(() => {
                loadFileContent(filePath, fileName);
            }, 500);
        }

        function loadFileContent(filePath, fileName) {
            const fileViewerContent = document.getElementById('fileViewerContent');
            const fileExtension = fileName ? fileName.split('.').pop().toLowerCase() : '';
            
            // Try to load and display the file
            fetch(filePath)
                .then(response => response.blob())
                .then(blob => {
                    if (['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'].includes(fileExtension)) {
                        showImagePreview(blob, fileName);
                    } else if (fileExtension === 'pdf') {
                        showPdfPreview(blob, fileName);
                    } else {
                        showGenericPreview(fileName);
                    }
                })
                .catch(error => {
                    console.error('Error loading file:', error);
                    showGenericPreview(fileName);
                });
        }

        function showImagePreview(blob, fileName) {
            const fileViewerContent = document.getElementById('fileViewerContent');
            const imageUrl = URL.createObjectURL(blob);
            
            fileViewerContent.innerHTML = `
                <div class="w-full h-full flex items-center justify-center">
                    <img src="${escapeHtml(imageUrl)}" alt="${escapeHtml(fileName)}" class="max-w-full max-h-full object-contain rounded-lg shadow-lg" />
                </div>
            `;
        }

        function showPdfPreview(blob, fileName) {
            const fileViewerContent = document.getElementById('fileViewerContent');
            const pdfUrl = URL.createObjectURL(blob);
            
            fileViewerContent.innerHTML = `
                <div class="w-full h-full flex items-center justify-center">
                    <iframe src="${escapeHtml(pdfUrl)}" class="w-full h-full rounded-lg border border-gray-200 dark:border-gray-700" frameborder="0"></iframe>
                </div>
            `;
        }

        function showGenericPreview(fileName) {
            const fileViewerContent = document.getElementById('fileViewerContent');
            const fileExtension = fileName ? fileName.split('.').pop().toLowerCase() : '';
            
            fileViewerContent.innerHTML = `
                <div class="w-full h-full flex flex-col items-center justify-center">
                    <div class="text-center max-w-md">
                        <div class="w-24 h-24 mx-auto mb-4 bg-gray-100 dark:bg-gray-800 rounded-lg flex items-center justify-center">
                            <span class="material-symbols-outlined text-4xl text-gray-400 dark:text-gray-600">description</span>
                        </div>
                        <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-2">${escapeHtml(fileName)}</h4>
                        <p class="text-gray-500 dark:text-gray-400 mb-4">
                            ${fileExtension ? `Preview not available for .${fileExtension} files.` : 'Preview not available for this file type.'} 
                            You can download the file using the button below.
                        </p>
                    </div>
                </div>
            `;
        }

        function closeFileViewerModal() {
            document.getElementById('fileViewerModal').classList.add('hidden');
            currentFileData = null;
            
            // Clean up any blob URLs
            const fileViewerContent = document.getElementById('fileViewerContent');
            const images = fileViewerContent.querySelectorAll('img, iframe');
            images.forEach(element => {
                if (element.src && element.src.startsWith('blob:')) {
                    URL.revokeObjectURL(element.src);
                }
            });
        }

        function downloadCurrentFile() {
            if (currentFileData && currentFileData.path) {
                const link = document.createElement('a');
                link.href = currentFileData.path;
                link.download = currentFileData.name || 'document';
                link.target = '_blank';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }
        }

        function getStatusBadgeClass(status) {
            switch (status.toLowerCase()) {
                case 'eligible': return 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                case 'partially eligible': return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                case 'not eligible': return 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                case 'recognized': return 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                case 'pending review': return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                default: return 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
            }
        }

        function getScoreBadgeClass(score) {
            if (score >= 90) return 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
            if (score >= 70) return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
            return 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
        }

        // Redirect script for port handling
    </script>
</body>
</html>
