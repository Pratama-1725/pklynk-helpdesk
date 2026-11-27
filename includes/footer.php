        </main>
        <footer class="footer">
            &copy; <?= date('Y') ?> <?= e(APP_NAME) ?> &middot; <?= e(APP_SCHOOL) ?>
        </footer>
    </div>
</div>
<?php foreach (($pageScripts ?? []) as $src): ?>
<script src="<?= e($src) ?>" crossorigin="anonymous"></script>
<?php endforeach; ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach (($pageAssetScripts ?? []) as $src): ?>
<script src="<?= e(asset($src)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
