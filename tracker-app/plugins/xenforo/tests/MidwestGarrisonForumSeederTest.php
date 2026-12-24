<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Xenforo\Tests;

use App\Models\Event;
use App\Models\OauthLogin;
use App\Models\Organization;
use App\Models\Trooper;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use TroopTracker\Plugins\Xenforo\Auth\XenforoLoginProvider;
use TroopTracker\Plugins\Xenforo\Database\Seeders\MidwestGarrisonForumSeeder;
use TroopTracker\Plugins\Xenforo\Models\EventThread;
use TroopTracker\Plugins\Xenforo\Models\OrganizationForum;

class MidwestGarrisonForumSeederTest extends TestCase
{
    use RefreshDatabase;
    use UsesXenforoPlugin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableXenforo();
    }

    public function test_it_sets_forums_and_groups_on_the_garrison_squad_and_clubs(): void
    {
        $legion = Organization::factory()->asOrganization()->withName('501st Legion')->create();
        $garrison = Organization::factory()->asRegion()->withParent($legion)->withName('Midwest Garrison')->create();
        $squad = Organization::factory()->asUnit()->withParent($garrison)->withName('332nd Blurrg Squad')->create();
        $rebels = Organization::factory()->asOrganization()->withName('Rebel Legion')->create();

        (new MidwestGarrisonForumSeeder)->run();

        $forum = OrganizationForum::forOrganization($garrison->id);
        $this->assertSame(222, $forum->event_forum_id);
        $this->assertSame(332, $forum->archive_forum_id);
        $this->assertSame(1504, $forum->active_group_id);

        $this->assertSame(1503, OrganizationForum::forOrganization($squad->id)->active_group_id);
        $this->assertSame(836, OrganizationForum::forOrganization($rebels->id)->active_group_id);
        //  visitors from other garrisons are members of the 501st itself
        $legion_forum = OrganizationForum::forOrganization($legion->id);
        $this->assertSame(1510, $legion_forum->active_group_id);
        $this->assertSame(1012, $legion_forum->retired_group_id);
        $this->assertNull($legion_forum->event_forum_id);
    }

    public function test_it_links_imported_events_to_their_legacy_threads(): void
    {
        Schema::create('events', function (Blueprint $table): void
        {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('thread_id')->default(0);
            $table->unsignedBigInteger('post_id')->default(0);
        });

        $with_thread = Event::factory()->create();
        $without_thread = Event::factory()->create();

        DB::table('events')->insert([
            ['id' => $with_thread->id, 'thread_id' => 501, 'post_id' => 601],
            ['id' => $without_thread->id, 'thread_id' => 0, 'post_id' => 0],
            //  a legacy row that wasn't imported
            ['id' => 999999, 'thread_id' => 502, 'post_id' => 602],
        ]);

        (new MidwestGarrisonForumSeeder)->run();

        $thread = EventThread::forEvent($with_thread->id);
        $this->assertSame(501, $thread->thread_id);
        $this->assertSame(601, $thread->post_id);
        $this->assertNull(EventThread::forEvent($without_thread->id));
        $this->assertSame(1, EventThread::query()->count());
    }

    public function test_it_does_nothing_for_threads_without_the_legacy_table(): void
    {
        (new MidwestGarrisonForumSeeder)->run();

        $this->assertSame(0, EventThread::query()->count());
    }

    public function test_it_links_imported_troopers_to_their_legacy_forum_accounts(): void
    {
        Schema::create('troopers', function (Blueprint $table): void
        {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('user_id')->default(0);
        });

        $linked_by_import = Trooper::factory()->create();
        $without_forum = Trooper::factory()->create();
        $already_linked = Trooper::factory()->create();
        $this->linkForum($already_linked, '900');
        $taken_forum_id = Trooper::factory()->create();

        DB::table('troopers')->insert([
            ['id' => $linked_by_import->id, 'user_id' => 701],
            ['id' => $without_forum->id, 'user_id' => 0],
            ['id' => $already_linked->id, 'user_id' => 702],
            //  someone already signed in with forum account 900 and it isn't this trooper's
            ['id' => $taken_forum_id->id, 'user_id' => 900],
            //  a legacy row that wasn't imported
            ['id' => 999999, 'user_id' => 703],
        ]);

        (new MidwestGarrisonForumSeeder)->run();
        //  a second run adds nothing
        (new MidwestGarrisonForumSeeder)->run();

        $this->assertSame(
            [$linked_by_import->id => '701', $already_linked->id => '900'],
            OauthLogin::where(OauthLogin::PROVIDER, XenforoLoginProvider::KEY)
                ->orderBy(OauthLogin::TROOPER_ID)
                ->pluck(OauthLogin::PROVIDER_ID, OauthLogin::TROOPER_ID)
                ->all(),
        );
    }

    public function test_it_marks_forum_linked_troopers_email_verified(): void
    {
        Schema::create('troopers', function (Blueprint $table): void
        {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('user_id')->default(0);
        });

        $linked_by_import = Trooper::factory()->withUnverifiedEmail()->create();
        $without_forum = Trooper::factory()->withUnverifiedEmail()->create();
        $verified_earlier = Trooper::factory()->create([
            Trooper::EMAIL_VERIFIED_AT => now()->subYear()->startOfSecond(),
        ]);
        $this->linkForum($verified_earlier, '900');

        DB::table('troopers')->insert([
            ['id' => $linked_by_import->id, 'user_id' => 701],
            ['id' => $without_forum->id, 'user_id' => 0],
            ['id' => $verified_earlier->id, 'user_id' => 900],
        ]);

        (new MidwestGarrisonForumSeeder)->run();

        $this->assertNotNull($linked_by_import->refresh()->email_verified_at);
        $this->assertNull($without_forum->refresh()->email_verified_at);
        $this->assertTrue(
            $verified_earlier->refresh()->email_verified_at->isSameDay(now()->subYear())
        );
    }

    public function test_it_does_nothing_for_forum_accounts_without_the_legacy_table(): void
    {
        Trooper::factory()->create();

        (new MidwestGarrisonForumSeeder)->run();

        $this->assertSame(0, OauthLogin::query()->count());
    }

    private function linkForum(Trooper $trooper, string $forum_user_id): void
    {
        OauthLogin::create([
            OauthLogin::TROOPER_ID => $trooper->id,
            OauthLogin::PROVIDER => XenforoLoginProvider::KEY,
            OauthLogin::PROVIDER_ID => $forum_user_id,
        ]);
    }
}
