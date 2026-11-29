<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\In\Http\Middleware;

use App\Application\Exception\CaptchaUnavailable;
use App\Application\Port\Out\Security\CaptchaVerifier;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Exige un token de reCAPTCHA v2 válido antes de ejecutar la acción.
 * Se usa en la recuperación de contraseña y en el rastreo público.
 * El token llega en la cabecera X-Recaptcha-Token (necesaria en GET) o en el cuerpo como recaptcha_token.
 * Solo se registra cuando RECAPTCHA_ENABLED=true: en local y en Postman las rutas siguen igual.
 */
final readonly class RecaptchaMiddleware implements MiddlewareInterface
{
    public const HEADER = 'X-Recaptcha-Token';
    private const MAX_TOKEN_LENGTH = 8192;

    public function __construct(private CaptchaVerifier $verifier)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = trim($request->getHeaderLine(self::HEADER));
        if ($token === '') {
            $body = $request->getParsedBody();
            $token = is_array($body) && is_string($body['recaptcha_token'] ?? null) ? trim($body['recaptcha_token']) : '';
        }

        try {
            $valid = $token !== '' && strlen($token) <= self::MAX_TOKEN_LENGTH && $this->verifier->verify($token);
        } catch (CaptchaUnavailable) {
            return $this->json(503, 'captcha_no_disponible', 'No se pudo verificar el reCAPTCHA. Intenta de nuevo en unos segundos.');
        }

        if (!$valid) {
            return $this->json(422, 'captcha_invalido', 'La verificación reCAPTCHA no es válida. Vuelve a marcar la casilla.');
        }

        return $handler->handle($request);
    }

    private function json(int $status, string $error, string $message): ResponseInterface
    {
        $response = new Response($status);
        $response->getBody()->write((string) json_encode(['message' => $message, 'error' => $error], JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json');
    }
}