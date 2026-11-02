</main>

<?php if (empty($fullWidth) && empty($bare)): ?>
    <footer class="site-footer">
        <div class="wood">
            <p class="footer-brand"><?= e(SITE_NAME) ?></p>
            <p>&copy; <?= date('Y') ?> &mdash; Antoine Guyanèse</p>
            <?php if (isLoggedIn()): ?>
                <div class="footer-links">
                    <a href="/?page=home">Jeux</a>
                    <a href="/?page=daily">Défi du jour</a>
                    <a href="/?page=leaderboard">Classement</a>
                    <a href="/?page=crew">Équipage</a>
                    <a href="/?page=profile">Carnet de bord</a>
                </div>
            <?php endif; ?>
            <p class="footer-note">hissez haut, et bon vent moussaillon !</p>
        </div>
    </footer>
<?php endif; ?>

</body>
</html>
