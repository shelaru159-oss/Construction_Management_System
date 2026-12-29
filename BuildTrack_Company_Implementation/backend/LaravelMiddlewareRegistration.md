# FR-01 Laravel middleware registration

Laravel 11/12 `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        'rbac-project' => \App\Http\Middleware\RbacProjectMiddleware::class,
    ]);
})
```

Laravel 10 `app/Http/Kernel.php`:

```php
protected $middlewareAliases = [
    'rbac-project' => \App\Http\Middleware\RbacProjectMiddleware::class,
];
```

Then ensure `RbacProjectMiddleware.php`, `PermissionService.php`, `ApprovalService.php`, and `ApprovalController.php` are placed under the matching Laravel namespaces/directories.
