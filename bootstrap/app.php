<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson()) return null;
            app(\App\Support\SecurityAudit::class)->record('unauthenticated_access', $request);

            return redirect()->guest(route('login'))->with('status', 'Your session has expired. Please sign in again.');
        });
        $exceptions->render(function (TokenMismatchException $exception, Request $request) {
            if ($request->expectsJson()) return null;
            if ($request->user()) {
                return redirect()->back()->with('status', 'This form expired. Please reload it and try again.');
            }

            app(\App\Support\SecurityAudit::class)->record('session_expired', $request);
            return redirect()->guest(route('login'))->with('status', 'Your session has expired. Please sign in again.');
        });
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if ($exception->getStatusCode() !== 403) return null;

            app(\App\Support\SecurityAudit::class)->record('access_denied', $request, $request->user(), [
                'exception_type' => class_basename($exception),
            ]);

            return null;
        });
        $exceptions->report(function (Throwable $exception): ?bool {
            $request = request();
            if ($exception instanceof AuthenticationException || $exception instanceof TokenMismatchException || $exception instanceof ValidationException || $exception instanceof \Illuminate\Auth\Access\AuthorizationException) return null;
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : null;
            if ($status === null || $status >= 500) {
                $reference = (string) \Illuminate\Support\Str::uuid();
                app(\App\Support\SecurityAudit::class)->record('application_error', $request, $request->user(), [
                    'exception_type' => class_basename($exception),
                    'reference' => $reference,
                ]);
                \Illuminate\Support\Facades\Log::error('Application error ['.$reference.']', [
                    'exception' => $exception,
                    'reference' => $reference,
                ]);
                return false;
            }

            return null;
        });
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->routeIs('admin.assessments.store', 'admin.assessments.update') && ! $request->expectsJson()) {
                return redirect($exception->redirectTo ?? url()->previous())
                    ->withInput($request->except(['consent.recipient_identity', 'consent.document', '_token']))
                    ->withErrors($exception->errors(), $request->input('_error_bag', $exception->errorBag));
            }
            if (! $request->routeIs('admin.therapy.*') || $request->expectsJson()) return null;
            $private = $request->only(['registration_data', 'registration_custom', 'date_of_birth', 'notes']);
            return redirect($exception->redirectTo ?? url()->previous())
                ->withInput($request->except(['registration_data', 'registration_custom', 'date_of_birth', 'notes', 'document', '_token']))
                ->with('therapy_private_old_input', Crypt::encryptString(json_encode($private, JSON_THROW_ON_ERROR)))
                ->withErrors($exception->errors(), $request->input('_error_bag', $exception->errorBag));
        });
    })->create();
