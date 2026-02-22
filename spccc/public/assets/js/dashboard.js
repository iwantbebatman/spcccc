/**
 * Dashboard JavaScript
 * Handles dynamic updates and interactions
 */

$(document).ready(function() {
    console.log('Dashboard loaded successfully');
    
    // Refresh statistics every 5 minutes
    setInterval(function() {
        refreshStatistics();
    }, 300000); // 5 minutes
    
    // Add loading animation on action button clicks
    $('.action-btn').on('click', function(e) {
        $(this).addClass('loading');
    });
    
    // Tooltip initialization (if using Bootstrap tooltips)
    if (typeof bootstrap !== 'undefined') {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    }
});

/**
 * Refresh dashboard statistics via AJAX
 */
function refreshStatistics() {
    $.ajax({
        url: '<?php echo WEB_ROOT; ?>/api/get_dashboard_stats.php',
        type: 'GET',
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                updateStatCards(response.data);
            }
        },
        error: function(xhr, status, error) {
            console.error('Error refreshing statistics:', error);
        }
    });
}

/**
 * Update statistic card values
 */
function updateStatCards(data) {
    if (data.total_students !== undefined) {
        $('.card-students .card-value').text(formatNumber(data.total_students));
    }
    if (data.total_appointments !== undefined) {
        $('.card-appointments .card-value').text(formatNumber(data.total_appointments));
    }
    if (data.total_prescriptions !== undefined) {
        $('.card-prescriptions .card-value').text(formatNumber(data.total_prescriptions));
    }
    if (data.total_doctors !== undefined) {
        $('.card-doctors .card-value').text(formatNumber(data.total_doctors));
    }
}

/**
 * Format number with thousand separator
 */
function formatNumber(num) {
    return new Intl.NumberFormat('en-US').format(num);
}

/**
 * Show toast notification
 */
function showToast(message, type = 'info') {
    var toastHtml = `
        <div class="toast align-items-center text-white bg-${type}" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    ${message}
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;
    
    var toastContainer = $('<div class="toast-container position-fixed bottom-0 end-0 p-3"></div>');
    toastContainer.append(toastHtml);
    $('body').append(toastContainer);
    
    var toast = new bootstrap.Toast(toastContainer.find('.toast')[0]);
    toast.show();
    
    setTimeout(function() {
        toastContainer.remove();
    }, 5000);
}
