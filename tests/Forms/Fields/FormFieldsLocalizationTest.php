<?php

namespace Tests\Forms\Fields;

use Facades\Statamic\Console\Processes\Composer;
use Facades\Statamic\Fields\FieldRepository;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Fields\Field;
use Statamic\Forms\Fields\FormFields;
use Tests\TestCase;

class FormFieldsLocalizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Composer::shouldReceive('isInstalled')->with('statamic/forms-pro')->andReturn(true)->byDefault();
    }

    #[Test]
    public function it_localizes_inline_fields()
    {
        $fields = $this->fields([
            ['handle' => 'name', 'field' => [
                'type' => 'short_answer',
                'display' => 'Name',
                'instructions' => 'Your name',
                'placeholder' => 'Jane',
                'localizations' => [
                    'fr' => ['display' => 'Nom', 'placeholder' => 'Jeanne'],
                    'de' => ['display' => 'Name (DE)'],
                ],
            ]],
        ])->localize('fr');

        $this->assertEquals([
            'type' => 'short_answer',
            'display' => 'Nom',
            'instructions' => 'Your name',
            'placeholder' => 'Jeanne',
        ], $fields->field('name')->config());
    }

    #[Test]
    public function it_strips_localizations_when_the_site_has_none()
    {
        $fields = $this->fields([
            ['handle' => 'name', 'field' => [
                'type' => 'short_answer',
                'display' => 'Name',
                'localizations' => ['fr' => ['display' => 'Nom']],
            ]],
        ])->localize('en');

        $this->assertEquals(['type' => 'short_answer', 'display' => 'Name'], $fields->field('name')->config());
    }

    #[Test]
    public function it_falls_back_when_a_localization_is_blank()
    {
        $fields = $this->fields([
            ['handle' => 'name', 'field' => [
                'type' => 'short_answer',
                'display' => 'Name',
                'instructions' => 'Your name',
                'localizations' => ['fr' => ['display' => '', 'instructions' => null]],
            ]],
        ])->localize('fr');

        $this->assertEquals('Name', $fields->field('name')->display());
        $this->assertEquals('Your name', $fields->field('name')->instructions());
    }

    #[Test]
    public function it_only_localizes_localizable_config()
    {
        $fields = $this->fields([
            ['handle' => 'name', 'field' => [
                'type' => 'short_answer',
                'display' => 'Name',
                'validate' => ['required'],
                'localizations' => ['fr' => ['type' => 'long_answer', 'validate' => [], 'handle' => 'nom']],
            ]],
        ])->localize('fr');

        $this->assertEquals([
            'type' => 'short_answer',
            'display' => 'Name',
            'validate' => ['required'],
        ], $fields->field('name')->config());
    }

    #[Test]
    public function it_localizes_options_as_a_whole()
    {
        $fields = $this->fields([
            ['handle' => 'color', 'field' => [
                'type' => 'dropdown',
                'options' => ['red' => 'Red', 'blue' => 'Blue'],
                'localizations' => ['fr' => ['options' => ['red' => 'Rouge', 'blue' => 'Bleu']]],
            ]],
        ])->localize('fr');

        $this->assertEquals(['red' => 'Rouge', 'blue' => 'Bleu'], $fields->field('color')->config()['options']);
    }

    #[Test]
    public function it_localizes_fields_inside_groups()
    {
        $fields = $this->fields([
            ['handle' => 'address', 'field' => [
                'type' => 'group',
                'display' => 'Address',
                'localizations' => ['fr' => ['display' => 'Adresse']],
                'fields' => [
                    ['handle' => 'city', 'field' => [
                        'type' => 'short_answer',
                        'display' => 'City',
                        'localizations' => ['fr' => ['display' => 'Ville']],
                    ]],
                ],
            ]],
        ])->localize('fr');

        $config = $fields->field('address')->config();

        $this->assertEquals('Adresse', $config['display']);
        $this->assertEquals(['type' => 'short_answer', 'display' => 'Ville'], $config['fields'][0]['field']);
    }

    #[Test]
    public function it_localizes_the_config_of_referenced_fields()
    {
        FieldRepository::shouldReceive('find')
            ->with('common.name')
            ->andReturnUsing(fn () => new Field('name', ['type' => 'text', 'display' => 'Name']));

        $fields = $this->fields([
            ['handle' => 'name', 'field' => 'common.name', 'config' => [
                'instructions' => 'Your name',
                'localizations' => ['fr' => ['display' => 'Nom', 'validate' => ['required']]],
            ]],
        ])->localize('fr');

        $this->assertEquals([
            'type' => 'text',
            'display' => 'Nom',
            'instructions' => 'Your name',
        ], $fields->field('name')->config());
    }

    #[Test]
    public function it_localizes_pages_and_sections()
    {
        $fields = (new FormFields([
            'pages' => [
                [
                    'id' => 'one',
                    'display' => 'Step one',
                    'instructions' => 'About you',
                    'button_label' => 'Next',
                    'previous_page_label' => 'Back',
                    'show_previous_button' => true,
                    'localizations' => ['fr' => [
                        'display' => 'Première étape',
                        'button_label' => 'Suivant',
                        'previous_page_label' => 'Retour',
                        'show_previous_button' => false,
                    ]],
                    'sections' => [
                        [
                            'display' => 'Details',
                            'instructions' => 'Tell us more',
                            'localizations' => ['fr' => ['display' => 'Détails']],
                            'fields' => [],
                        ],
                    ],
                ],
            ],
        ]))->localize('fr');

        $page = $fields->pages()->first();

        $this->assertEquals('Première étape', $page['display']);
        $this->assertEquals('About you', $page['instructions']);
        $this->assertEquals('Suivant', $page['button_label']);
        $this->assertEquals('Retour', $page['previous_page_label']);
        $this->assertTrue($page['show_previous_button']);
        $this->assertArrayNotHasKey('localizations', $page);

        $this->assertEquals([
            'display' => 'Détails',
            'instructions' => 'Tell us more',
            'fields' => [],
        ], $page['sections'][0]);
    }

    #[Test]
    public function it_leaves_the_original_contents_untouched()
    {
        $fields = $this->fields([
            ['handle' => 'name', 'field' => [
                'type' => 'short_answer',
                'display' => 'Name',
                'localizations' => ['fr' => ['display' => 'Nom']],
            ]],
        ]);

        $fields->localize('fr');

        $this->assertEquals(['fr' => ['display' => 'Nom']], $fields->field('name')->config()['localizations']);
    }

    #[Test]
    public function it_leaves_imports_alone()
    {
        $fields = $this->fields([['import' => 'common', 'prefix' => 'a_']])->localize('fr');

        $this->assertEquals([['import' => 'common', 'prefix' => 'a_']], $fields->items()->all());
    }

    private function fields(array $fields): FormFields
    {
        return new FormFields(['sections' => [['fields' => $fields]]]);
    }
}
