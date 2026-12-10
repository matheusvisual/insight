        </div>
    </main>
</div>
<div class="toast-stack" id="toasts"></div>
<?php foreach ($extraScripts ?? [] as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
<script src="assets/js/app.js?v=48"></script>
<?php if (!empty($inlineScript)): ?>
<script><?= $inlineScript ?></script>
<?php endif; ?>
</body>
</html>
