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
 * (docs/app-plan-settings-plan.md, Slices 0 and 2). Written before the plan's form, to pin what the page and the
 * bulk editor agreed on; what the form changed on purpose is set apart in the tests that say so.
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

    it('stores JSON, and an empty object reads back as an empty list', function () {
        savePlan($this, ['configurations' => ['blob' => '{}']])->assertRedirect();

        expect(planConfigurations($this)['blob'])->toBe([]);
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

    it('keeps a value the request leaves out, as the plan holds it', function () {
        savePlan($this, ['configurations' => ['text' => 'hello', 'count' => '9']])->assertRedirect();
        savePlan($this, ['configurations' => ['text' => 'bye']])->assertRedirect();

        expect(planConfigurations($this))->toMatchArray(['text' => 'bye', 'count' => 9]);
    });

    it('keeps a password the request leaves out', function () {
        savePlan($this, ['configurations' => ['secret' => 'hunter2']])->assertRedirect();
        $stored = planConfigurations($this)['secret'];

        savePlan($this, ['configurations' => ['text' => 'hello']])->assertRedirect();

        expect(planConfigurations($this)['secret'])->toBe($stored);
    });

    it('stores a setting the plan adds as its type keeps it', function () {
        savePlan($this, [
            'configurations' => ['extra' => '7'],
            'additionalConfigs' => ['extra' => ['name' => 'extra', 'type' => 'int', 'persistent' => false]],
        ])->assertRedirect();

        expect($this->plan->fresh()->setting('configurations.extra'))->toBe(7);
    });

    it('stores a setting the plan adds of type yaml or json', function () {
        savePlan($this, [
            'configurations' => ['extra' => ['A' => '1']],
            'additionalConfigs' => ['extra' => ['name' => 'extra', 'type' => 'yaml', 'persistent' => false]],
        ])->assertRedirect();

        $plan = $this->plan->fresh();

        expect($plan->setting('additionalConfigs.extra.type'))->toBe('yaml')
            ->and($plan->setting('configurations.extra'))->toBe(['A' => '1']);
    });

    it('does not keep a setting the plan added once the request no longer has it', function () {
        savePlan($this, [
            'configurations' => ['extra' => 'x'],
            'additionalConfigs' => ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => false]],
        ])->assertRedirect();
        savePlan($this, ['configurations' => ['text' => 'hello']])->assertRedirect();

        $plan = $this->plan->fresh();

        expect($plan->setting('additionalConfigs.extra'))->toBeNull()->and(planConfigurations($this))->not->toHaveKey('extra');
    });

    it('turns away a setting the plan adds under a name its profile declares, or that is reserved or not a name', function (string $name) {
        savePlan($this, [
            'configurations' => [$name => 'x'],
            'additionalConfigs' => [$name => ['name' => $name, 'type' => 'string', 'persistent' => false]],
        ])->assertSessionHasErrors("additionalConfigs.{$name}");

        expect($this->plan->fresh()->setting('additionalConfigs'))->toBeNull();
    })->with(['text', 'chart.name', 'pvc', '9lives', 'two words']);

    it('does not turn away a setting the plan already has, whatever it is named', function () {
        $this->plan->updateSettings(['additionalConfigs' => ['text' => ['name' => 'text', 'type' => 'string', 'persistent' => false]]]);
        $this->plan->save();

        savePlan($this, [
            'configurations' => ['text' => 'hello'],
            'additionalConfigs' => ['text' => ['name' => 'text', 'type' => 'string', 'persistent' => false]],
        ])->assertRedirect()->assertSessionHasNoErrors();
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

    it('keeps a setting of type enum that the plan adds, as the page does', function () {
        $extra = ['extra' => ['name' => 'extra', 'type' => 'enum', 'persistent' => false, 'options' => [['text' => 'A', 'value' => 'a']]]];

        saveBulk($this, ['extra' => 'a'], $extra)->assertRedirect();

        expect($this->other->fresh()->setting('additionalConfigs.extra.type'))->toBe('enum');
    });

    it('turns away a setting a plan adds under a name its profile declares', function () {
        saveBulk($this, ['text' => 'x'], ['text' => ['name' => 'text', 'type' => 'string', 'persistent' => false]])
            ->assertSessionHasErrors("plans.{$this->other->id}.additionalConfigs.text");
    });
});
