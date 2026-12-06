<?php

use App\AppPlan;
use App\Support\Facades\Application as ApplicationFacade;
use App\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\Applications\PlanSettingsDemoProfile;
use Tests\Support\TestSupports;

/**
 * What the plan's configuration page, and the bulk editor, store for each type of configuration
 * (docs/app-plan-settings-plan.md, Slice 0). It is written before anything changes, so that the form that replaces
 * the two keeps what they agree on and changes what they do not on purpose.
 */
beforeEach(function () {
    (new TestSupports)->seed();

    ApplicationFacade::register(new PlanSettingsDemoProfile);

    $this->user = User::where('username', 'demo')->firstOrFail();
    $this->application = ApplicationFacade::initialize('plan_settings_demo');
    $this->plan = AppPlan::factory()->create(['application_id' => $this->application->id]);
    $this->url = "/admin/apps/{$this->application->slug}/plans/{$this->plan->id}/configurations";
});

function savePlan($test, array $payload)
{
    return $test->actingAs($test->user)->put($test->url, $payload);
}

function planConfigurations($test, ?AppPlan $plan = null): array
{
    return (array) ($plan ?? $test->plan)->fresh()->setting('configurations');
}

describe('the plan page', function () {
    it('stores each value as its type keeps it', function () {
        savePlan($this, ['configurations' => [
            'text' => 'hello', 'count' => '7', 'flag' => '1', 'blob' => '{"b": 2}', 'map' => ['A' => '1', 'B' => '2'], 'kind' => 'b',
        ]])->assertRedirect();

        expect(planConfigurations($this))->toMatchArray([
            'text' => 'hello', 'count' => 7, 'flag' => true, 'blob' => ['b' => 2], 'map' => ['A' => '1', 'B' => '2'], 'kind' => 'b',
        ]);
    });

    it('puts the default back for a name the request leaves out', function () {
        savePlan($this, ['configurations' => ['text' => 'hello']])->assertRedirect();

        expect(planConfigurations($this))->toMatchArray(['text' => 'hello', 'count' => 3, 'flag' => false, 'kind' => 'a', 'blob' => ['a' => 1], 'map' => []]);
    });

    it('stores JSON as an object, and an empty one as `{}`', function () {
        savePlan($this, ['configurations' => ['blob' => '{}']])->assertRedirect();

        expect(DB::table('app_plans')->where('id', $this->plan->id)->value('settings'))->toContain('"blob":{}');
    });

    it('turns away JSON that is not JSON, and stores nothing', function () {
        $before = DB::table('app_plans')->where('id', $this->plan->id)->value('settings');

        savePlan($this, ['configurations' => ['blob' => '{not json']])->assertSessionHasErrors('configurations.blob');

        expect(DB::table('app_plans')->where('id', $this->plan->id)->value('settings'))->toBe($before);
    });

    it('stores a password encrypted, keeps it when the field is blank, and does not encrypt it twice', function () {
        savePlan($this, ['configurations' => ['secret' => 'hunter2', 'blob' => '{}']])->assertRedirect();

        $stored = planConfigurations($this)['secret'];
        expect($stored)->not->toBe('hunter2')->and(Crypt::decryptString($stored))->toBe('hunter2');

        savePlan($this, ['configurations' => ['secret' => '', 'blob' => '{}']])->assertRedirect();
        expect(planConfigurations($this)['secret'])->toBe($stored);

        savePlan($this, ['configurations' => ['secret' => $stored, 'blob' => '{}']])->assertRedirect();
        expect(Crypt::decryptString(planConfigurations($this)['secret']))->toBe('hunter2');
    });

    it('stores a setting the plan adds, with its definition', function () {
        savePlan($this, [
            'configurations' => ['extra' => 'x'],
            'additionalConfigs' => ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => false]],
        ])->assertRedirect();

        $plan = $this->plan->fresh();

        expect($plan->setting('configurations.extra'))->toBe('x')
            ->and($plan->setting('additionalConfigs.extra.type'))->toBe('string');
    });

    // What the page does today and the plan's form changes on purpose (docs/app-plan-settings-plan.md, Slice 2)
    describe('and does today what the plan\'s form changes', function () {
        it('keeps a setting the plan adds as the text it was sent, not as its type', function () {
            savePlan($this, [
                'configurations' => ['extra' => '7'],
                'additionalConfigs' => ['extra' => ['name' => 'extra', 'type' => 'int', 'persistent' => false]],
            ])->assertRedirect();

            expect($this->plan->fresh()->setting('configurations.extra'))->toBe('7');
        });

        it('does not keep a setting of a type it has no rule for (yaml, json)', function () {
            savePlan($this, [
                'configurations' => ['extra' => ['A' => '1']],
                'additionalConfigs' => ['extra' => ['name' => 'extra', 'type' => 'yaml', 'persistent' => false]],
            ])->assertRedirect();

            expect($this->plan->fresh()->setting('additionalConfigs.extra'))->toBeNull();
        });

        it('replaces a secret with the default when the request leaves it out', function () {
            savePlan($this, ['configurations' => ['secret' => 'hunter2']])->assertRedirect();
            savePlan($this, ['configurations' => ['text' => 'hello']])->assertRedirect();

            expect(planConfigurations($this)['secret'])->toBe('');
        });
    });
});

describe('the bulk editor', function () {
    beforeEach(function () {
        $this->other = AppPlan::factory()->create(['application_id' => $this->application->id]);
    });

    function saveBulk($test, array $configurations, array $additional = [], ?AppPlan $plan = null)
    {
        $plan ??= $test->other;

        return $test->actingAs($test->user)->put("/admin/apps/{$test->application->slug}/plans/bulk-edit/configurations", [
            'plan_ids' => [$plan->id],
            'plans' => [$plan->id => ['configurations' => $configurations, 'additionalConfigs' => $additional]],
        ]);
    }

    it('stores what the plan page stores, for the same input', function () {
        $input = ['text' => 'hello', 'count' => '7', 'flag' => '1', 'blob' => '{"b": 2}', 'map' => ['A' => '1'], 'kind' => 'b'];

        savePlan($this, ['configurations' => $input])->assertRedirect();
        saveBulk($this, $input)->assertRedirect();

        expect(planConfigurations($this, $this->other))->toEqual(planConfigurations($this));
    });

    it('stores the extra settings a plan has, with the page\'s types', function () {
        $extra = ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => false]];

        saveBulk($this, ['extra' => 'x'], $extra)->assertRedirect();

        expect($this->other->fresh()->setting('configurations.extra'))->toBe('x');
    });

    describe('and does today what the plan\'s form changes', function () {
        it('does not keep a setting of type enum that the plan adds, which the page does', function () {
            $extra = ['extra' => ['name' => 'extra', 'type' => 'enum', 'persistent' => false, 'options' => [['text' => 'A', 'value' => 'a']]]];

            saveBulk($this, ['extra' => 'a'], $extra)->assertRedirect();
            expect($this->other->fresh()->setting('additionalConfigs.extra'))->toBeNull();

            savePlan($this, ['configurations' => ['extra' => 'a'], 'additionalConfigs' => $extra])->assertRedirect();
            expect($this->plan->fresh()->setting('additionalConfigs.extra.type'))->toBe('enum');
        });
    });
});
