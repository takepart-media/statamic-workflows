<?php

use Statamic\Facades\User;
use TakepartMedia\Workflows\Contracts\InstanceView;
use TakepartMedia\Workflows\Workflow\DefinitionValidationException;
use TakepartMedia\Workflows\Workflow\SubjectLinks;
use TakepartMedia\Workflows\Workflow\Views\InstanceViewContext;
use TakepartMedia\Workflows\Workflow\Views\InstanceViews;
use TakepartMedia\Workflows\Workflow\WorkflowDefinitionWriter;

/*
 * Views per workflow (metadata.views): which detail page, a manager page or
 * not, in the widgets or not — and a project's own detail view.
 */

class PressTestView implements InstanceView
{
    public function props(InstanceViewContext $context): array
    {
        return ['press' => ['workflow' => $context->workflow, 'state' => $context->state, 'title' => $context->props['instance']['subject']['title'] ?? null]];
    }
}

beforeEach(function () {
    config()->set('workflows.views', []);
    InstanceViews::flush();
    $this->makeCollection('pages', ['body' => ['type' => 'textarea']]);
    $this->entry = $this->makeEntry('pages', ['title' => 'Hello']);
    $this->admin = User::make()->email('admin@example.com')->makeSuper();
    $this->admin->save();
    $this->writeSimple = fn (array $views = []) => $this->writeWorkflow('simple', $this->minimalWorkflow('simple', [
        'metadata' => array_filter(['nav' => ['slug' => 'simple'], 'views' => $views ?: null]),
    ]));
});

function detailUrl($test, array $query = []): string
{
    return cp_route('workflows.workflow.show', ['slug' => 'simple', 'id' => $test->entry->id()] + $query);
}

it('renders the default summary unless the workflow says otherwise', function () {
    ($this->writeSimple)();

    $page = $this->actingAs($this->admin)->get(detailUrl($this))->assertOk()->viewData('page');

    expect($page['component'])->toBe('WorkflowsInstance');
});

it('leads to the entry editor without a detail view, passing a comment along', function () {
    ($this->writeSimple)(['detail' => 'none']);

    $this->actingAs($this->admin)->get(detailUrl($this, ['comment' => 12]))
        ->assertRedirect($this->entry->editUrl().'?comment=12');
    $this->actingAs($this->admin)->get(cp_route('workflows.show', ['id' => $this->entry->id(), 'workflow' => 'simple']))
        ->assertRedirect($this->entry->editUrl());

    $field = (new Statamic\Fields\Field('workflow_actions', ['type' => 'workflow_actions']))->setParent($this->entry);
    expect($field->fieldtype()->preProcess(null)['workflow_url'])->toBeNull();
});

it('renders a project view with its own props', function () {
    config()->set('workflows.views', ['press' => [
        'label' => 'Press', 'component' => 'PressInstanceView', 'class' => PressTestView::class,
    ]]);
    InstanceViews::flush();
    ($this->writeSimple)(['detail' => 'press']);

    $page = $this->actingAs($this->admin)->get(detailUrl($this))->assertOk()->viewData('page');

    expect($page['component'])->toBe('PressInstanceView')
        ->and($page['props']['view'])->toBe('press')
        ->and($page['props']['press'])->toBe(['workflow' => 'simple', 'state' => $page['props']['instance']['current_state'], 'title' => 'Hello'])
        // The base props are all there too.
        ->and($page['props'])->toHaveKeys(['instance', 'actions', 'comments', 'history', 'places']);
});

it('validates the detail view against what the workflow may pick', function () {
    ($this->writeSimple)();
    $writer = app(WorkflowDefinitionWriter::class);
    $with = fn (array $views) => $this->minimalWorkflow('simple', ['metadata' => ['nav' => ['slug' => 'simple'], 'views' => $views]]);

    expect(fn () => $writer->save('simple', $with(['detail' => 'nope'])))->toThrow(DefinitionValidationException::class)
        // The translation page needs a localization workflow.
        ->and(fn () => $writer->save('simple', $with(['detail' => 'translation'])))->toThrow(DefinitionValidationException::class)
        ->and(fn () => $writer->save('simple', $with(['queue' => 'yes'])))->toThrow(DefinitionValidationException::class);

    config()->set('workflows.views', ['press' => ['component' => 'PressInstanceView', 'workflows' => ['other']]]);
    InstanceViews::flush();
    expect(fn () => $writer->save('simple', $with(['detail' => 'press'])))->toThrow(DefinitionValidationException::class);

    config()->set('workflows.views', ['press' => ['component' => 'PressInstanceView', 'workflows' => ['simple']]]);
    InstanceViews::flush();
    $writer->save('simple', $with(['detail' => 'none', 'queue' => false, 'widgets' => false]));
    $writer->save('simple', $with(['detail' => 'press']));
});

it('drops the manager page with queue: false', function () {
    ($this->writeSimple)(['queue' => false]);

    $this->actingAs($this->admin)->get(cp_route('workflows.workflow', ['slug' => 'simple']))
        ->assertRedirect(cp_route('dashboard'));

    expect(app(SubjectLinks::class)->managerUrl('simple'))->toBeNull();

    ($this->writeSimple)();
    expect(app(SubjectLinks::class)->managerUrl('simple'))->toBe(cp_route('workflows.workflow', ['slug' => 'simple']));
});

it('takes a workflow out of the widgets with widgets: false', function () {
    ($this->writeSimple)(['widgets' => false]);
    $this->writeWorkflow('other', $this->minimalWorkflow('other', ['collections' => ['pages']]));

    $widget = new class extends Statamic\Widgets\Widget
    {
        use TakepartMedia\Workflows\Widgets\Concerns\PresentsPersonalEntries;

        public function names(): ?array
        {
            return $this->workflowsConfig();
        }
    };

    expect($widget->names())->toBe(['other']);
});

class PressListTestView implements TakepartMedia\Workflows\Contracts\QueueView
{
    public function props(TakepartMedia\Workflows\Workflow\Views\QueueViewContext $context): array
    {
        return ['pressCount' => 3, 'seenWorkflow' => $context->workflow];
    }
}

it('renders a project listing page and keeps true/false working', function () {
    config()->set('workflows.views', ['press_list' => [
        'type' => 'queue', 'label' => 'Press list', 'component' => 'PressWorkflowListView', 'class' => PressListTestView::class,
    ]]);
    InstanceViews::flush();
    ($this->writeSimple)(['queue' => 'press_list']);

    $page = $this->actingAs($this->admin)->get(cp_route('workflows.workflow', ['slug' => 'simple']))->assertOk()->viewData('page');

    expect($page['component'])->toBe('PressWorkflowListView')
        ->and($page['props']['pressCount'])->toBe(3)
        ->and($page['props']['seenWorkflow'])->toBe('simple')
        ->and($page['props'])->toHaveKeys(['workflow', 'columns', 'listingUrl'])
        // A queue view is not offered as a detail view.
        ->and(InstanceViews::find('press_list'))->toBeNull();

    ($this->writeSimple)(['queue' => true]);
    expect($this->actingAs($this->admin)->get(cp_route('workflows.workflow', ['slug' => 'simple']))->viewData('page')['component'])->toBe('WorkflowsQueue');

    $writer = app(WorkflowDefinitionWriter::class);
    $with = fn ($queue) => $this->minimalWorkflow('simple', ['metadata' => ['nav' => ['slug' => 'simple'], 'views' => ['queue' => $queue]]]);
    $writer->save('simple', $with('press_list'));
    $writer->save('simple', $with('none'));
    expect(fn () => $writer->save('simple', $with('nope')))->toThrow(DefinitionValidationException::class);
});
