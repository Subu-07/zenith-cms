<?php

declare(strict_types=1);

namespace Zenith\Http\Admin\Support;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Impulse\Impulse;

/**
 * Responses for admin controllers.
 *
 * Pages are Impulse pages. Forms are sent by the admin client's useForm()
 * with fetch, and get JSON back: { redirect } on success, which the client
 * visits, or 422 { message, errors } to show next to the fields.
 */
final class AdminResponder
{
    public function __construct(
        private readonly Impulse $impulse,
        private readonly Responder $responder,
        private readonly Flash $flash,
    ) {
    }

    /** @param array<string, mixed> $props */
    public function page(ServerRequestInterface $request, string $component, array $props = []): ResponseInterface
    {
        return $this->impulse->render($request, $component, $props);
    }

    /** A successful form: show $message on the next page, which is $url. */
    public function redirect(string $url, ?string $message = null, string $type = 'success'): ResponseInterface
    {
        if ($message !== null) {
            $this->flash->set($message, $type);
        }

        return $this->responder->json(['redirect' => $url]);
    }

    /** @param array<string, string> $errors field => message */
    public function invalid(array $errors, int $status = 422, string $message = 'Please correct the highlighted fields.'): ResponseInterface
    {
        return $this->responder->json(['message' => $message, 'errors' => (object) $errors], $status);
    }

    /**
     * The submitted form fields.
     *
     * @return array<string, mixed>
     */
    public static function input(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (is_array($body)) {
            /** @var array<string, mixed> $body */
            return $body;
        }

        $decoded = json_decode((string) $request->getBody(), true);

        /** @var array<string, mixed> */
        return is_array($decoded) ? $decoded : [];
    }
}
