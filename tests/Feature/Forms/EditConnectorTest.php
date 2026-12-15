<?php

namespace Tests\Feature\Forms;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Form;
use Statamic\Facades\User;
use Tests\FakesRoles;
use Tests\PreventSavingStacheItemsToDisk;
use Tests\TestCase;

class EditConnectorTest extends TestCase
{
    use FakesRoles;
    use PreventSavingStacheItemsToDisk;

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']['statamic.forms.forms'] = $this->fakeStacheDirectory.'/forms';
    }

    #[Test]
    public function it_shows_the_edit_page()
    {
        $this->setTestRoles(['test' => ['access cp', 'edit forms', 'view form submissions']]);
        $user = tap(User::make()->assignRole('test'))->save();
        $form = tap(Form::make('test')->connections([
            'email' => [['id' => 'abc', 'to' => 'foo@example.com']],
        ]))->save();

        $this
            ->actingAs($user)
            ->get(cp_route('forms.connect.edit', [$form->handle(), 'email']))
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('forms/connect/Edit', false)
                ->where('connector.handle', 'email')
                ->where('connector.title', 'Email')
                ->where('component.name', 'email-connector')
                ->missing('component.props.action')
                ->missing('config')
                ->has('suggestableFields')
                ->where('action', cp_route('forms.connect.update', [$form->handle(), 'email']))
                ->where('isConfigured', true)
                ->where('value.0.id', 'abc')
                ->where('value.0.to', ['foo@example.com'])
                ->where('value.0.enabled', true)
                ->where('value.0.conditions', []));
    }

    #[Test]
    public function it_suggests_the_site_as_a_condition_field_when_multisite_is_enabled()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'url' => 'http://localhost/', 'locale' => 'en_US'],
            'fr' => ['name' => 'French', 'url' => 'http://localhost/fr/', 'locale' => 'fr_FR'],
        ]);

        $this->setTestRoles(['test' => ['access cp', 'edit forms', 'view form submissions']]);
        $user = tap(User::make()->assignRole('test'))->save();
        $form = tap(Form::make('test')->formFields([
            'fields' => [['handle' => 'name', 'field' => ['type' => 'short_answer']]],
        ]))->save();

        $this
            ->actingAs($user)
            ->get(cp_route('forms.connect.edit', [$form->handle(), 'email']))
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->has('suggestableFields', 2)
                ->where('suggestableFields.0.handle', 'name')
                ->where('suggestableFields.1.handle', '_site')
                ->where('suggestableFields.1.config.options', ['en' => 'English', 'fr' => 'French']));
    }

    #[Test]
    public function it_does_not_suggest_the_site_as_a_condition_field_on_a_single_site()
    {
        $this->setTestRoles(['test' => ['access cp', 'edit forms', 'view form submissions']]);
        $user = tap(User::make()->assignRole('test'))->save();
        $form = tap(Form::make('test')->formFields([
            'fields' => [['handle' => 'name', 'field' => ['type' => 'short_answer']]],
        ]))->save();

        $this
            ->actingAs($user)
            ->get(cp_route('forms.connect.edit', [$form->handle(), 'email']))
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page->has('suggestableFields', 1));
    }

    #[Test]
    public function it_404s_if_the_connector_doesnt_exist()
    {
        $this->setTestRoles(['test' => ['access cp', 'edit forms', 'view form submissions']]);
        $user = tap(User::make()->assignRole('test'))->save();
        $form = tap(Form::make('test'))->save();

        $this
            ->actingAs($user)
            ->get(cp_route('forms.connect.edit', [$form->handle(), 'unknown']))
            ->assertNotFound();
    }

    #[Test]
    #[DataProvider('editOnlyPermissionsProvider')]
    public function it_denies_access_with_only_edit_permissions(array $permissions)
    {
        $this->setTestRoles(['test' => ['access cp', ...$permissions]]);
        $user = tap(User::make()->assignRole('test'))->save();
        $form = tap(Form::make('test'))->save();

        $this
            ->from('/original')
            ->actingAs($user)
            ->get(cp_route('forms.connect.edit', [$form->handle(), 'email']))
            ->assertRedirect('/original')
            ->assertSessionHas('error');
    }

    public static function editOnlyPermissionsProvider(): array
    {
        return [
            'edit forms' => [['edit forms']],
            'edit test form' => [['edit test form']],
        ];
    }

    #[Test]
    public function it_denies_access_if_you_dont_have_permission()
    {
        $this->setTestRoles(['test' => ['access cp']]);
        $user = tap(User::make()->assignRole('test'))->save();
        $form = tap(Form::make('test'))->save();

        $this
            ->from('/original')
            ->actingAs($user)
            ->get(cp_route('forms.connect.edit', [$form->handle(), 'email']))
            ->assertRedirect('/original')
            ->assertSessionHas('error');
    }
}
