<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use TakepartMedia\Workflows\Subjects\EloquentSubject;
use TakepartMedia\Workflows\Subjects\ModelProvider;
use TakepartMedia\Workflows\Subjects\Subjects;
use TakepartMedia\Workflows\Workflow\DefinitionLoader;
use TakepartMedia\Workflows\Workflow\WorkflowResolver;
use TakepartMedia\Workflows\Workflow\WorkflowStateStore;

/*
 * A project's own model as a workflow subject, without Runway
 * (config/workflows.php → subjects, `models:` in the workflow).
 */

class CaseFile extends Model
{
    protected $connection = 'workflow';

    protected $table = 'case_files';

    protected $guarded = [];
}

class CaseFileProvider extends ModelProvider
{
    public function modelClass(): string
    {
        return CaseFile::class;
    }

    public function editUrl(Model $model): ?string
    {
        return 'https://example.test/cases/'.$model->getKey();
    }
}

beforeEach(function () {
    Schema::connection('workflow')->create('case_files', function ($table) {
        $table->id();
        $table->string('name')->nullable();
        $table->timestamps();
    });

    config()->set('workflows.subjects', ['case' => CaseFileProvider::class]);
    Subjects::flush();

    $definition = $this->minimalWorkflow('cases');
    $definition['collections'] = [];
    $definition['models'] = ['case'];
    $this->writeWorkflow('cases', $definition);

    $this->case = CaseFile::create(['name' => 'Water damage']);
});

it('identifies a provider model and finds it again', function () {
    $subject = Subjects::forModel($this->case);

    expect($subject)->toBeInstanceOf(EloquentSubject::class)
        ->and($subject->id())->toBe('model::case::'.$this->case->id)
        ->and($subject->resourceHandle())->toBe('case')
        ->and($subject->title())->toBe('Water damage')
        ->and($subject->editUrl())->toBe('https://example.test/cases/'.$this->case->id)
        ->and(Subjects::find($subject->id())->model()->is($this->case))->toBeTrue()
        ->and(Subjects::find('model::case::999'))->toBeNull()
        ->and(Subjects::find('model::unknown::1'))->toBeNull()
        ->and(app(WorkflowResolver::class)->forEntry($subject))->toBe('cases');
});

it('runs transitions and renders the summary for it', function () {
    $admin = User::make()->email('admin@example.com')->makeSuper();
    $admin->save();
    $subject = Subjects::forModel($this->case);

    $this->actingAs($admin)
        ->postJson(cp_route('workflows.api.apply', ['id' => $subject->id(), 'name' => 'submit', 'workflow' => 'cases']))
        ->assertOk();

    expect(app(WorkflowStateStore::class)->get($subject->id(), 'cases'))->toBe('review');

    $page = $this->actingAs($admin)->get(cp_route('workflows.show', ['id' => $subject->id(), 'workflow' => 'cases']))
        ->assertOk()->viewData('page');
    expect($page['props']['instance']['subject']['title'])->toBe('Water damage');
});

it('asks the provider who may see and edit it', function () {
    config()->set('statamic.users.repositories.file.paths.roles', $this->tempPath('users/roles.yaml'));
    Role::make('caseworker')->permissions(['access cp', 'view case'])->save();
    $viewer = User::make()->email('viewer@example.com')->assignRole('caseworker');
    $viewer->save();
    $stranger = User::make()->email('stranger@example.com');
    $stranger->save();
    $subject = Subjects::forModel($this->case);

    expect($subject->viewableBy(User::find($viewer->id())))->toBeTrue()
        ->and($subject->editableBy(User::find($viewer->id())))->toBeFalse()
        ->and($subject->viewableBy(User::find($stranger->id())))->toBeFalse();
});

it('keeps the models list through a save', function () {
    $definition = $this->minimalWorkflow('cases');
    $definition['collections'] = [];
    $definition['models'] = ['case'];

    app(TakepartMedia\Workflows\Workflow\WorkflowDefinitionWriter::class)->save('cases', $definition);

    expect(app(DefinitionLoader::class)->raw('cases')['models'])->toBe(['case']);
});
