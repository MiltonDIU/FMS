{!! \App\Helpers\ErrorPage::render(
    isset($exception) && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
        ? $exception->getStatusCode()
        : 500,
    $exception ?? null
) !!}
