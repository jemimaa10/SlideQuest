<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only if the model in the given route parameter belongs to
 * the logged-in user. Used as `owner:deck` or `owner:play`. Someone else's deck
 * answers 404, so its existence is not given away.
 */
class EnsureOwner
{
    public function handle(Request $request, Closure $next, string $parameter): Response
    {
        $model = $request->route($parameter);

        if ($model instanceof Model && $model->getAttribute('user_id') !== $request->user()?->id) {
            abort(404);
        }

        return $next($request);
    }
}
