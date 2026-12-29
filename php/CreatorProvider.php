<?php

declare(strict_types=1);

namespace Creator;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Contracts\Servers\UpdatesServerDockerImage;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Events\Server\OperationCompleted;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class CreatorProvider extends ExtensionProvider
{
    private const array TABLES = ['moves', 'runs', 'servers', 'pictures', 'games', 'told', 'shares', 'options'];

    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // What the activity log says. The panel reads its own words from files, so ours are files beside them.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerRootRoutes($this->extensionPath('routes', 'files.php'), 'creator-files');
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->call(TickCommand::run(...))->name('creator')->everyMinute()->when(TickCommand::waits(...)));

        // The one door every start goes through: the node asks for the settings of a server before it starts it.
        $this->app->make(Router::class)->pushMiddlewareToGroup('daemon', Door::class);
        Event::listen(static function (RequestSending $sending): void {
            Door::announce($sending);
        });
        $this->wrapAction(SendsServerPower::class, fn (SendsServerPower $inner): SendsServerPower => new HoldsPower($inner));
        $this->wrapAction(UpdatesServerVariable::class, fn (UpdatesServerVariable $inner): UpdatesServerVariable => new HoldsVariable($inner));
        $this->wrapAction(UpdatesServerDockerImage::class, fn (UpdatesServerDockerImage $inner): UpdatesServerDockerImage => new HoldsImage($inner));

        // These run inside the panel's own transaction: a wish knows its server from the moment it exists, and forgets it when it goes.
        Server::created(static function (Server $server): void {
            if (Maker::$making !== null) {
                Made::query()->whereKey(Maker::$making)->where('status', Made::MAKING)->update(['server_id' => $server->id, 'server_uuid' => $server->uuid, 'status' => Made::INSTALLING, 'tries' => 0, 'try_at' => now()->getTimestamp() + 120, 'changed_at' => now()->getTimestamp()]);
            }
        });
        Server::deleted(static function (Server $server): void {
            Made::query()->where('server_id', $server->id)->whereIn('status', [Made::READY, Made::FINISHING])->update(['server_id' => null, 'status' => Made::GONE, 'try_at' => null, 'changed_at' => now()->getTimestamp()]);
            // One that is being made: whoever makes it hears why, and says it.
            Made::query()->where('server_id', $server->id)->update(['server_id' => null]);
            DB::table('creator_runs')->where('server_id', $server->id)->delete();
            Move::query()->where('server_id', $server->id)->delete();
        });
        Server::updated(static function (Server $server): void {
            // The new owner has the server, and it takes from their share.
            $server->wasChanged('owner_id') && Made::query()->where('server_id', $server->id)->update(['user_id' => $server->owner_id]);
        });
        User::deleted(static function (User $user): void {
            Made::query()->where('user_id', $user->id)->update(['user_id' => null, 'status' => Made::GONE, 'try_at' => null]);
            Share::query()->where(['kind' => 'person', 'of' => $user->id])->delete();
            DB::table('creator_told')->where('user_id', $user->id)->delete();
            Move::query()->where('user_id', $user->id)->delete();
        });
        Event::listen(static function (OperationCompleted $done): void {
            if ($done->operation === 'install' && ($id = Made::query()->where('server_uuid', $done->serverUuid)->where('status', Made::INSTALLING)->value('id')) !== null) {
                // A moment later: the node is still busy with its own end of the installation.
                MakeServer::dispatch($id)->delay(2);
            }
        });

        // The servers stay as they are. The book goes with the extension. When the panel says that it is removed, the files are gone already: what
        // clears up is read before.
        Event::listen(static function (ExtensionRemoving $removing): void {
            $removing->manifest->id === 'creator' && class_exists(Files::class);
        });
        Event::listen(static function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'creator') {
                foreach (self::TABLES as $table) {
                    Schema::dropIfExists("creator_$table");
                }
                DB::table('migrations')->where('migration', '2026_12_28_100000_create_creator_tables')->delete();
                File::deleteDirectory(Files::folder());
            }
        });
    }
}
