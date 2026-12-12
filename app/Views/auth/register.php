<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>申請一般帳號<?= $this->endSection() ?>
<?= $this->section('head') ?>
    <script defer src="<?= esc(base_url('js/auth-slideshow.js'), 'attr') ?>"></script>
    <script defer src="<?= esc(base_url('js/password-visibility.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <section class="login-panel">
        <?= $this->include('auth/room_slideshow') ?>
        <div class="login-content">
            <h1>申請一般帳號</h1>
            <p>帳號經管理員核准後即可登入。</p>
            <?php foreach ((array) (session('error') ?? session('errors')) as $error): ?>
                <p class="form-error" role="alert"><?= esc($error) ?></p>
            <?php endforeach ?>
            <form method="post" action="<?= esc(url_to('register'), 'attr') ?>">
                <?= csrf_field() ?>
                <label class="login-field">使用者名稱
                    <input type="text" name="username" value="<?= old('username', '', 'attr') ?>" autocomplete="username" required>
                </label>
                <label class="login-field">電子郵件
                    <input type="email" name="email" value="<?= old('email', '', 'attr') ?>" autocomplete="email" required>
                </label>
                <?= view('auth/password_field', [
                    'field' => 'password',
                    'label' => '密碼',
                    'autocomplete' => 'new-password',
                ], ['saveData' => false]) ?>
                <?= view('auth/password_field', [
                    'field' => 'password_confirm',
                    'label' => '確認密碼',
                    'autocomplete' => 'new-password',
                ], ['saveData' => false]) ?>
                <button type="submit" class="action-button">送出申請</button>
            </form>
            <a href="<?= esc(url_to('login'), 'attr') ?>">返回會員登入</a>
        </div>
    </section>
<?= $this->endSection() ?>
