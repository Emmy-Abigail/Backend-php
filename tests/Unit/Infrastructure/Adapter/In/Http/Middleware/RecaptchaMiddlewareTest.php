<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Adapter\In\Http\Middleware;

use App\Application\Exception\CaptchaUnavailable;
use App\Application\Port\Out\Security\CaptchaVerifier;
use App\Infrastructure\Adapter\In\Http\Middleware\RecaptchaMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

class RecaptchaMiddlewareTest extends TestCase
{
    #[Test]
    public function tokenValidoEnLaCabeceraDejaPasar(): void
    {
        $verifier = $this->createMock(CaptchaVerifier::class);
        $verifier->expects($this->once())->method('verify')->with('token-ok')->willReturn(true);

        $request = $this->request('GET', '/api/v1/tracking/K7M2PQ9XWD')->withHeader('X-Recaptcha-Token', 'token-ok');
        $response = (new RecaptchaMiddleware($verifier))->process($request, $this->handlerQueSeEjecuta());

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function tokenValidoEnElCuerpoDejaPasar(): void
    {
        $verifier = $this->createMock(CaptchaVerifier::class);
        $verifier->expects($this->once())->method('verify')->with('token-ok')->willReturn(true);

        $request = $this->request('POST', '/api/v1/auth/password-reset/request')
            ->withParsedBody(['correo' => 'ana@riva.pe', 'recaptcha_token' => 'token-ok']);
        $response = (new RecaptchaMiddleware($verifier))->process($request, $this->handlerQueSeEjecuta());

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function sinTokenResponde422SinLlamarAGoogle(): void
    {
        $verifier = $this->createMock(CaptchaVerifier::class);
        $verifier->expects($this->never())->method('verify');

        $response = (new RecaptchaMiddleware($verifier))->process(
            $this->request('POST', '/api/v1/auth/password-reset/request')->withParsedBody(['correo' => 'ana@riva.pe']),
            $this->handlerQueNoSeEjecuta(),
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('captcha_invalido', json_decode((string) $response->getBody(), true)['error']);
    }

    #[Test]
    public function tokenRechazadoPorGoogleResponde422(): void
    {
        $verifier = $this->createMock(CaptchaVerifier::class);
        $verifier->method('verify')->willReturn(false);

        $response = (new RecaptchaMiddleware($verifier))->process(
            $this->request('GET', '/api/v1/tracking/K7M2PQ9XWD')->withHeader('X-Recaptcha-Token', 'inventado'),
            $this->handlerQueNoSeEjecuta(),
        );

        $this->assertSame(422, $response->getStatusCode());
    }

    #[Test]
    public function tokenDemasiadoLargoResponde422SinLlamarAGoogle(): void
    {
        $verifier = $this->createMock(CaptchaVerifier::class);
        $verifier->expects($this->never())->method('verify');

        $response = (new RecaptchaMiddleware($verifier))->process(
            $this->request('GET', '/api/v1/tracking/K7M2PQ9XWD')->withHeader('X-Recaptcha-Token', str_repeat('a', 8193)),
            $this->handlerQueNoSeEjecuta(),
        );

        $this->assertSame(422, $response->getStatusCode());
    }

    #[Test]
    public function googleNoRespondeDevuelve503(): void
    {
        $verifier = $this->createMock(CaptchaVerifier::class);
        $verifier->method('verify')->willThrowException(new CaptchaUnavailable('No se pudo verificar el captcha'));

        $response = (new RecaptchaMiddleware($verifier))->process(
            $this->request('GET', '/api/v1/tracking/K7M2PQ9XWD')->withHeader('X-Recaptcha-Token', 'token-ok'),
            $this->handlerQueNoSeEjecuta(),
        );

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('captcha_no_disponible', json_decode((string) $response->getBody(), true)['error']);
    }

    private function request(string $method, string $path): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest($method, $path);
    }

    private function handlerQueSeEjecuta(): RequestHandlerInterface
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturn((new ResponseFactory())->createResponse(200));

        return $handler;
    }

    private function handlerQueNoSeEjecuta(): RequestHandlerInterface
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        return $handler;
    }
}
