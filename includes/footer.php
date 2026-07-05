<?php
declare(strict_types=1);
?>
    </div>
</main>
<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3"></div>
<script>
window.initialToasts = <?= json_encode($toasts ?? [], JSON_THROW_ON_ERROR) ?>;
</script>
</body>
</html>