<?php

declare(strict_types=1);

use App\Infrastructure\Adapter\In\Http\Action\Tracking\GetTrackingAction;
use App\Infrastructure\Adapter\In\Http\Middleware\RateLimitMiddleware;
use App\Infrastructure\Adapter\In\Http\Middleware\RecaptchaMiddleware;
use Slim\App;

return static function (
    App $app,
    GetTrackingAction $getTrackingAction,
    RateLimitMiddleware $trackingRateLimitMiddleware,
    ?RecaptchaMiddleware $recaptchaMiddleware = null,
): void {
    // Público (sin token) para el cliente final; el límite de consultas evita que se adivinen códigos.
    $route = $app->get('/api/v1/tracking/{trackingId}', $getTrackingAction);
    if ($recaptchaMiddleware !== null) {
        // Pedido del profesor: reCAPTCHA en la pantalla publica de rastreo. El token va en X-Recaptcha-Token.
        $route->add($recaptchaMiddleware);
    }
    // Se agrega al final para ejecutarse primero: un abuso se corta antes de consultar a Google.
    $route->add($trackingRateLimitMiddleware);
};
