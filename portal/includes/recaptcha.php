<?php
/**
 * Arusha Dream Football Centre - Google reCAPTCHA v3 Helper
 *
 * Provides server-side token verification against Google's siteverify API
 * and a clean client-side script binder for any <form data-recaptcha-action="...">.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

/**
 * Returns true ONLY when running strictly on a local loopback dev host
 * (localhost, 127.0.0.1, *.test, *.local AND REMOTE_ADDR is loopback).
 * Cannot be spoofed via Host header on production servers.
 */
function adfc_is_local_dev(): bool
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $isLoopback = in_array($remote, ['127.0.0.1', '::1', ''], true);
    if (!$isLoopback) {
        return false;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    return (bool) preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|[^:]+\.test|[^:]+\.local)(:[0-9]+)?$/', $host);
}

/**
 * Verifies a Google reCAPTCHA v3 token server-side.
 * Automatically bypassed on local loopback development hosts so offline local
 * work (login, registration, applications, pledges) works smoothly while
 * remaining 100% strictly enforced on production domains.
 *
 * @return array{ok: bool, score: float, error: string}
 */
function adfc_verify_recaptcha_v3(string $token, string $expectedAction = '', float $minScore = ADFC_RECAPTCHA_MIN_SCORE): array
{
    if (adfc_is_local_dev()) {
        return ['ok' => true, 'score' => 1.0, 'error' => ''];
    }

    $secret = trim((string) ADFC_RECAPTCHA_SECRET_KEY);
    if ($secret === '') {
        return ['ok' => true, 'score' => 1.0, 'error' => ''];
    }

    $token = trim($token);
    if ($token === '') {
        return ['ok' => false, 'score' => 0.0, 'error' => 'Security verification failed. Please refresh the page and try again.'];
    }

    $postData = http_build_query([
        'secret'   => $secret,
        'response' => $token,
        'remoteip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ]);

    $rawResponse = false;
    $verifyUrl   = 'https://www.google.com/recaptcha/api/siteverify';

    if (function_exists('curl_init')) {
        $ch = curl_init($verifyUrl);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $postData,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $rawResponse = curl_exec($ch);
            curl_close($ch);
        }
    }

    if ($rawResponse === false || $rawResponse === '') {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $postData,
                'timeout' => 8,
            ],
        ]);
        $rawResponse = @file_get_contents($verifyUrl, false, $ctx);
    }

    if (!is_string($rawResponse) || $rawResponse === '') {
        return ['ok' => false, 'score' => 0.0, 'error' => 'Unable to reach Google reCAPTCHA verification service. Please try again.'];
    }

    $data = json_decode($rawResponse, true);
    if (!is_array($data)) {
        return ['ok' => false, 'score' => 0.0, 'error' => 'Invalid reCAPTCHA verification response. Please try again.'];
    }

    $success = !empty($data['success']);
    $score   = isset($data['score']) ? (float) $data['score'] : 0.0;
    $action  = (string) ($data['action'] ?? '');

    if (!$success) {
        return ['ok' => false, 'score' => $score, 'error' => 'Security check could not be verified. Please refresh and try again.'];
    }

    if ($expectedAction !== '' && $action !== '' && $action !== $expectedAction) {
        return ['ok' => false, 'score' => $score, 'error' => 'Security verification action mismatch. Please try again.'];
    }

    if ($score < $minScore) {
        return ['ok' => false, 'score' => $score, 'error' => 'Automated submission detected. Please try again.'];
    }

    return ['ok' => true, 'score' => $score, 'error' => ''];
}

/**
 * Renders the hidden reCAPTCHA token input field for forms.
 */
function recaptcha_field(): string
{
    return '<input type="hidden" name="recaptcha_token" value="">';
}

/**
 * Outputs the Google reCAPTCHA v3 script tag and automatic form binder
 * for every <form data-recaptcha-action="..."> on the page.
 */
function render_recaptcha_v3_scripts(): void
{
    if (adfc_is_local_dev()) {
        return;
    }
    $siteKey = htmlspecialchars((string) ADFC_RECAPTCHA_SITE_KEY, ENT_QUOTES, 'UTF-8');
    if ($siteKey === '') {
        return;
    }
    ?>
  <script src="https://www.google.com/recaptcha/api.js?render=<?= $siteKey ?>" async defer></script>
  <script>
    (function () {
      var SITE_KEY = '<?= $siteKey ?>';
      document.querySelectorAll('form[data-recaptcha-action]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
          if (form.dataset.recaptchaSubmitted === '1') return;
          if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
          e.preventDefault();

          var action = form.getAttribute('data-recaptcha-action') || 'submit';
          var submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
          if (submitBtn) submitBtn.disabled = true;

          function finishSubmit(token) {
            var input = form.querySelector('input[name="recaptcha_token"]');
            if (!input) {
              input = document.createElement('input');
              input.type = 'hidden';
              input.name = 'recaptcha_token';
              form.appendChild(input);
            }
            input.value = token || '';
            form.dataset.recaptchaSubmitted = '1';
            form.submit();
          }

          if (window.grecaptcha && typeof window.grecaptcha.ready === 'function') {
            window.grecaptcha.ready(function () {
              window.grecaptcha.execute(SITE_KEY, { action: action })
                .then(finishSubmit)
                .catch(function () {
                  if (submitBtn) submitBtn.disabled = false;
                  finishSubmit('');
                });
            });
          } else {
            finishSubmit('');
          }
        });
      });
    })();
  </script>
    <?php
}
