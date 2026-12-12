<?php $inputId = 'auth-' . $field; ?>
<div class="login-field">
    <label for="<?= esc($inputId, 'attr') ?>"><?= esc($label) ?></label>
    <div class="password-entry">
        <input type="password" id="<?= esc($inputId, 'attr') ?>" name="<?= esc($field, 'attr') ?>"
            autocomplete="<?= esc($autocomplete, 'attr') ?>" required>
        <button type="button" class="password-toggle" data-password-toggle hidden
            aria-controls="<?= esc($inputId, 'attr') ?>" aria-pressed="false"
            aria-label="<?= esc('顯示' . $label, 'attr') ?>" title="顯示密碼">
            <span class="password-eye" aria-hidden="true"></span>
        </button>
    </div>
</div>
