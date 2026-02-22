<?php
/**
 * Footer Include
 * Shared across all pages
 * 
 * USAGE: <?php include(INCLUDES_PATH . '/footer.php'); ?>
 */
?>
    </div> <!-- End main-content -->

    <!-- Footer -->
    <footer class="bg-dark text-white text-center py-4 mt-5">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> <strong><?php echo APP_NAME; ?></strong> | Version <?php echo APP_VERSION; ?></p>
            <p class="text-muted small">
                <a href="#" class="text-muted">Privacy Policy</a> | 
                <a href="#" class="text-muted">Terms of Service</a> | 
                <a href="#" class="text-muted">Contact Support</a>
            </p>
        </div>
    </footer>

    <!-- Bootstrap JS from CDN -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script src="<?php echo ASSETS_URL; ?>/js/script.js"></script>
    
    <?php if (isset($additional_js)): ?>
        <?php foreach ($additional_js as $js): ?>
            <script src="<?php echo ASSETS_URL; ?>/js/<?php echo htmlspecialchars($js); ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
