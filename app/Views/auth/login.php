<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>會員登入<?= $this->endSection() ?>
<?= $this->section('head') ?>
    <script defer src="<?= esc(base_url('js/auth-slideshow.js'), 'attr') ?>"></script>
    <script defer src="<?= esc(base_url('js/password-visibility.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <section class="login-panel">
        <?= $this->include('auth/room_slideshow') ?>
        <div class="login-content">
            <h1>會員登入</h1>
            <?php foreach ((array) (session('error') ?? session('errors')) as $error): ?>
                <p class="form-error" role="alert"><?= esc($error) ?></p>
            <?php endforeach ?>
            <?php if (session('message')): ?>
                <p class="account-notice" role="status"><?= esc(session('message')) ?></p>
            <?php endif ?>
            <form method="post" action="<?= esc(url_to('login'), 'attr') ?>">
                <?= csrf_field() ?>
                <label class="login-field">電子郵件
                    <input type="email" name="email" value="<?= old('email', '', 'attr') ?>" autocomplete="username" required>
                </label>
                <?= view('auth/password_field', [
                    'field' => 'password',
                    'label' => '密碼',
                    'autocomplete' => 'current-password',
                ], ['saveData' => false]) ?>
                <?php if (setting('Auth.sessionConfig')['allowRemembering']): ?>
                    <label><input type="checkbox" name="remember" <?= old('remember') ? 'checked' : '' ?>> 記住我的登入狀態</label>
                <?php endif ?>
                <button type="submit" class="action-button">登入</button>
            </form>
            <?php if (setting('Auth.allowRegistration')): ?>
                <a href="<?= esc(url_to('register'), 'attr') ?>">申請一般帳號</a>
            <?php endif ?>
        </div>
    </section>
<?= $this->endSection() ?>
