<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;

class CentralUserProvider extends EloquentUserProvider
{
    /**
     * Resolve a central user by username or email from a single global namespace.
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $identifier = $credentials['login']
            ?? $credentials['username']
            ?? $credentials['email']
            ?? null;

        if (blank($identifier)) {
            return null;
        }

        return $this->newModelQuery()
            ->where(function ($query) use ($identifier): void {
                $query->where('email', $identifier)
                    ->orWhere('username', $identifier);
            })
            ->first();
    }
}
