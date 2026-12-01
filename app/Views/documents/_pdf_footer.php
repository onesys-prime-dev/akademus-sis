<div class="pdf-footer">
    <div class="pdf-footer__row">
        <div class="pdf-footer__code">
            Verification code: <?= esc($verificationCode) ?><br>
            Verify at: <?= esc($verifyUrl) ?>
        </div>
        <div class="pdf-footer__qr"><img src="<?= $qrDataUri ?>" width="70" height="70"></div>
    </div>
</div>
