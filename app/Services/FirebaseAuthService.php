<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Kreait\Firebase\Factory;
use Throwable;

class FirebaseAuthService
{
    public function __construct(
        private readonly ?FirebaseAuth $firebaseAuth = null,
    ) {}

    /**
     * Verify a Firebase ID token and find or create the matching Laravel user.
     *
     * @throws AuthenticationException
     */
    public function verifyAndSyncUser(string $idToken): User
    {
        if (trim($idToken) === '') {
            throw new AuthenticationException('Firebase ID token is missing.');
        }

        $claims = $this->verifyIdToken($idToken);

        $firebaseUid = (string) ($claims['sub'] ?? $claims['user_id'] ?? '');
        $email = isset($claims['email']) ? (string) $claims['email'] : '';

        if ($firebaseUid === '' || $email === '') {
            throw new AuthenticationException('Firebase token is missing required identity claims.');
        }

        $name = isset($claims['name']) && trim((string) $claims['name']) !== ''
            ? trim((string) $claims['name'])
            : (strstr($email, '@', true) ?: 'Reader');

        return DB::transaction(function () use ($firebaseUid, $email, $name): User {
            $user = User::query()
                ->where('firebase_uid', $firebaseUid)
                ->first();

            if ($user) {
                if ($user->email !== $email) {
                    $user->email = $email;
                }
                if ($user->name === '' && $name !== '') {
                    $user->name = $name;
                }
                if ($user->isDirty()) {
                    $user->save();
                }

                return $user;
            }

            // Link an existing user by email only if it has no firebase_uid yet.
            $existingByEmail = User::query()
                ->where('email', $email)
                ->whereNull('firebase_uid')
                ->first();

            if ($existingByEmail) {
                $existingByEmail->firebase_uid = $firebaseUid;
                if ($existingByEmail->name === '' && $name !== '') {
                    $existingByEmail->name = $name;
                }
                $existingByEmail->save();

                return $existingByEmail;
            }

            // New registrations always receive the 'user' role (FR-06, NFR-12).
            return User::query()->create([
                'firebase_uid' => $firebaseUid,
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'role' => User::ROLE_USER,
                'is_active' => true,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AuthenticationException
     */
    protected function verifyIdToken(string $idToken): array
    {
        try {
            $auth = $this->resolveFirebaseAuth();
            $verifiedToken = $auth->verifyIdToken($idToken);

            return $verifiedToken->claims()->all();
        } catch (AuthenticationException $e) {
            throw $e;
        } catch (Throwable) {
            throw new AuthenticationException('Invalid or expired Firebase ID token.');
        }
    }

    protected function resolveFirebaseAuth(): FirebaseAuth
    {
        if ($this->firebaseAuth instanceof FirebaseAuth) {
            return $this->firebaseAuth;
        }

        $factory = new Factory;

        $credentials = config('services.firebase.credentials');
        if (is_string($credentials) && $credentials !== '') {
            $resolvedPath = str_starts_with($credentials, '/')
                ? $credentials
                : base_path($credentials);

            if (! is_file($resolvedPath)) {
                throw new AuthenticationException('Firebase service account credentials file not found.');
            }

            $factory = $factory->withServiceAccount($resolvedPath);
        } else {
            $projectId = config('services.firebase.project_id');
            if (is_string($projectId) && $projectId !== '') {
                $factory = $factory->withProjectId($projectId);
            }
        }

        return $factory->createAuth();
    }
}
