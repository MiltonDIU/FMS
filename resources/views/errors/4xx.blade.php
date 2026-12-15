{!! \App\Helpers\ErrorPage::render(
    isset($exception) && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
        ? $exception->getStatusCode()
        : 400,
    $exception ?? null
) !!}
