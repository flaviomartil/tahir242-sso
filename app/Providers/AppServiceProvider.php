<?php

namespace App\Providers;

use App\Domain\Access\Models\AccessRequest;
use App\Domain\Access\Models\AccessReviewCampaign;
use App\Domain\Audit\Models\AuthEvent;
use App\Domain\Audit\SecurityAlerts;
use App\Domain\Federation\ApiScopes;
use App\Domain\Federation\Models\Application;
use App\Domain\Helpdesk\Models\Ticket;
use App\Domain\Identity\Models\Department;
use App\Domain\Identity\Models\User;
use App\Domain\Requests\Models\ChangeRequest;
use App\Domain\Requests\Models\NewStaffRequest;
use App\Policies\AccessReviewCampaignPolicy;
use App\Policies\ApplicationPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\ReadOnlyRecordPolicy;
use App\Policies\UserPolicy;
use App\Support\Database\SqlServerConnection;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\OAuthFlow;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // SQL Server: return BIGINT ids as integers, like the other databases.
        Connection::resolverFor('sqlsrv', fn ($pdo, $database, $prefix, $config) => new SqlServerConnection($pdo, $database, $prefix, $config));
    }

    public function boot(): void
    {
        // Admin tables never force sideways scrolling on phones: rows become stacked cards.
        Table::configureUsing(fn (Table $table) => $table->stackedOnMobile());

        // Server-to-server API: 120 calls a minute per application.
        RateLimiter::for('application-api', fn (Request $request) => Limit::perMinute(120)
            ->by('app:'.($request->attributes->get('application')?->getKey() ?? $request->ip())));

        $this->documentApi();
        $this->registerPolicies();

        // Alert the security team whenever someone gets an admin-console role.
        Event::listen(function (RoleAttachedEvent $event): void {
            if (! $event->model instanceof User) {
                return;
            }

            $names = collect(is_iterable($event->rolesOrIds) ? $event->rolesOrIds : [$event->rolesOrIds])
                ->map(fn ($role) => match (true) {
                    $role instanceof Role => $role->name,
                    is_numeric($role) => Role::find($role)?->name,
                    default => (string) $role,
                })
                ->filter(fn (?string $name) => in_array($name, User::ADMIN_ROLES, true))
                ->values()
                ->all();

            if ($names !== []) {
                /** @var User|null $by */
                $by = auth()->user();
                app(SecurityAlerts::class)->adminRoleGranted($event->model, $names, $by);
            }
        });
    }

    /**
     * Admin console permissions. Filament authorizes create and edit pages and
     * table actions through these policies, not through a resource's
     * canCreate()/canEdit()/canDelete(), so the rules live here only.
     */
    private function registerPolicies(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Application::class, ApplicationPolicy::class);
        Gate::policy(AccessReviewCampaign::class, AccessReviewCampaignPolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);

        foreach ([AccessRequest::class, ChangeRequest::class, NewStaffRequest::class, Ticket::class, AuthEvent::class] as $model) {
            Gate::policy($model, ReadOnlyRecordPolicy::class);
        }
    }

    /**
     * OpenAPI documentation at /docs/api (Scramble), for super-admins and
     * application owners. Describes the client-credentials flow and scopes.
     */
    private function documentApi(): void
    {
        Gate::define('viewApiDocs', fn (?User $user) => (bool) $user?->hasAnyRole(['super-admin', 'app-owner']));

        Scramble::configure()
            ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/v1/'))
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->info->description = <<<'MD'
                    Server-to-server API for applications registered in the SSO.

                    **Authentication.** Get an access token with the OAuth 2.0 *client credentials* grant using the
                    application's client ID and secret, asking for the scopes you need (space-separated):

                    ```
                    POST /oauth/token
                    grant_type=client_credentials&client_id=…&client_secret=…&scope=users.read roles.read
                    ```

                    Send it as `Authorization: Bearer <token>`. Tokens are short-lived; request a new one when you get `401`.

                    **Limits.** Every call only sees the calling application's own users and requests. An application may
                    only use the scopes an administrator enabled for it (Applications → Single sign-on); others get `403`.
                    120 calls per minute per application (`429` after that).
                    MD;

                $openApi->secure(
                    SecurityScheme::oauth2()->flow('clientCredentials', function (OAuthFlow $flow): void {
                        $flow->tokenUrl(url('/oauth/token'));
                        foreach (ApiScopes::all() as $scope => $description) {
                            $flow->addScope($scope, $description);
                        }
                    }),
                );
            });
    }
}
