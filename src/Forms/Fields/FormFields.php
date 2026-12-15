<?php

namespace Statamic\Forms\Fields;

use Facades\Statamic\Fields\FieldRepository;
use Facades\Statamic\Forms\Fields\FormFieldtypeRepository;
use Illuminate\Support\Collection;
use Statamic\Exceptions\FieldsetNotFoundException;
use Statamic\Exceptions\FormFieldtypeNotFoundException;
use Statamic\Facades;
use Statamic\Facades\Blink;
use Statamic\Facades\Fieldset as FieldsetRepository;
use Statamic\Fields\Blueprint;
use Statamic\Fields\FieldsetRecursionStack;
use Statamic\Statamic;
use Statamic\Support\Arr;

use function Statamic\trans as __;

class FormFields
{
    public const array LOCALIZABLE_PAGE_KEYS = ['display', 'instructions', 'button_label', 'previous_page_label'];
    public const array LOCALIZABLE_SECTION_KEYS = ['display', 'instructions'];
    public const array LOCALIZABLE_FIELD_KEYS = ['display', 'instructions'];

    public function __construct(protected array $contents)
    {
    }

    public function contents(): array
    {
        return $this->contents;
    }

    /**
     * Get the fields with the given site's localizations applied.
     *
     * Translatable values may be overridden per site through a "localizations" array
     * on pages, sections and fields. Anything a site doesn't override falls back to
     * the regular value. The localizations themselves are stripped from the result.
     */
    public function localize(string $site): static
    {
        $contents = $this->contents;

        if (isset($contents['pages'])) {
            $contents['pages'] = array_map(fn ($page) => $this->localizePage($page, $site), $contents['pages']);
        }

        if (isset($contents['sections'])) {
            $contents['sections'] = array_map(fn ($section) => $this->localizeSection($section, $site), $contents['sections']);
        }

        return new static($contents);
    }

    private function localizePage(array $page, string $site): array
    {
        $page = $this->applyLocalizations($page, $site, self::LOCALIZABLE_PAGE_KEYS);

        if (isset($page['sections'])) {
            $page['sections'] = array_map(fn ($section) => $this->localizeSection($section, $site), $page['sections']);
        }

        return $page;
    }

    private function localizeSection(array $section, string $site): array
    {
        $section = $this->applyLocalizations($section, $site, self::LOCALIZABLE_SECTION_KEYS);

        if (isset($section['fields'])) {
            $section['fields'] = array_map(fn ($item) => $this->localizeItem($item, $site), $section['fields']);
        }

        return $section;
    }

    private function localizeItem(mixed $item, string $site): mixed
    {
        if (! is_array($item) || isset($item['import']) || ! isset($item['field'])) {
            return $item;
        }

        if (is_string($item['field'])) {
            if (isset($item['config'])) {
                $type = FieldRepository::find($item['field'])?->type();

                $item['config'] = $this->applyLocalizations($item['config'], $site, $this->localizableKeys($type));
            }

            return $item;
        }

        $item['field'] = $this->applyLocalizations($item['field'], $site, $this->localizableKeys($item['field']['type'] ?? 'short_answer'));

        if (is_array($item['field']['fields'] ?? null)) {
            $item['field']['fields'] = array_map(fn ($child) => $this->localizeItem($child, $site), $item['field']['fields']);
        }

        return $item;
    }

    private function applyLocalizations(array $item, string $site, array $keys): array
    {
        $localized = collect(Arr::get($item, "localizations.{$site}", []))
            ->only($keys)
            ->filter(fn ($value) => filled($value))
            ->all();

        return [...Arr::except($item, 'localizations'), ...$localized];
    }

    private function localizableKeys(?string $type): array
    {
        try {
            return FormFieldtypeRepository::find($type ?? 'short_answer')->localizableConfigKeys();
        } catch (FormFieldtypeNotFoundException) {
            return self::LOCALIZABLE_FIELD_KEYS;
        }
    }

    public function pages(): Collection
    {
        $pages = isset($this->contents['pages'])
            ? collect($this->contents['pages'])
            : collect([['sections' => $this->contents['sections'] ?? []]]);

        if ($pages->count() > 1 && ! Statamic::formsProInstalled()) {
            $pages = collect([['sections' => $pages->flatMap(fn (array $page): array => $page['sections'] ?? [])->all()]]);
        }

        return $pages->map(fn (array $page, int $index): array => [
            ...$page,
            'id' => $page['id'] ?? ($pages->count() === 1 ? 'main' : 'page_'.($index + 1)),
        ]);
    }

    public function sections(): Collection
    {
        return $this->pages()->flatMap(fn (array $page): array => $page['sections'] ?? []);
    }

    public function items(): Collection
    {
        return $this->sections()->flatMap(fn (array $section): array => $section['fields'] ?? []);
    }

    public function fields(): Collection
    {
        return $this->items()->flatMap(function (array $config): array {
            if (isset($config['import'])) {
                return $this->getImportedFields($config);
            }

            if (is_string($config['field'])) {
                return [$config['handle'] => $this->getReferencedField($config)];
            }

            return [$config['handle'] => new FormField($config['handle'], $config['field'])];
        })->filter();
    }

    public function field(string $handle): ?FormField
    {
        return $this->fields()->get($handle);
    }

    public function toBlueprint(?string $handle = null, ?string $namespace = null): Blueprint
    {
        $tabs = $this->pages()
            ->mapWithKeys(function (array $page, int $index): array {
                $sections = collect($page['sections'] ?? [])
                    ->map(function (array $section): array {
                        return [
                            ...$section,
                            'fields' => collect($section['fields'] ?? [])
                                ->reject(fn (array $config): bool => $this->isHidden($config))
                                ->values()
                                ->map(function (array $config): array {
                                    if (isset($config['import']) || is_string($config['field'])) {
                                        return $config;
                                    }

                                    $formField = $this->field($config['handle']);

                                    return [
                                        'handle' => $config['handle'],
                                        'field' => Arr::removeNullValues($formField->toFieldArray()),
                                    ];
                                })
                                ->all(),
                        ];
                    })
                    ->all();

                return [
                    $page['id'] => [
                        ...Arr::except($page, 'id'),
                        'display' => $page['display'] ?? __('Page :current of :total', ['current' => $index + 1, 'total' => $this->pages()->count()]),
                        'sections' => $sections,
                    ],
                ];
            })
            ->all();

        $blueprint = Facades\Blueprint::make()->setNamespace($namespace);

        if ($handle) {
            $blueprint->setHandle($handle);
        }

        // The contents are set last so that anything the blueprint
        // cached under its handle and namespace gets forgotten.
        return $blueprint->setContents(['tabs' => $tabs]);
    }

    private function isHidden(array $config): bool
    {
        if (isset($config['import'])) {
            return false;
        }

        $fieldConfig = is_string($config['field'])
            ? array_merge(FieldRepository::find($config['field'])?->config() ?? [], $config['config'] ?? [])
            : $config['field'];

        return (bool) ($fieldConfig['hidden'] ?? false);
    }

    /**
     * Borrowed from \Statamic\Fields\Fields.
     */
    private function getReferencedField(array $config): FormField
    {
        if (! $field = FieldRepository::find($config['field'])) {
            throw new \Exception("Field {$config['field']} not found.");
        }

        if ($overrides = Arr::get($config, 'config')) {
            $field->setConfig(array_merge($field->config(), $overrides));
        }

        return new FormField($field->handle(), $field->config());
    }

    /**
     * Borrowed from \Statamic\Fields\Fields.
     */
    private function getImportedFields(array $config): array
    {
        $recursion = tap(app(FieldsetRecursionStack::class))->push($config['import']);

        $blink = 'form-fields-imported-fields-'.md5(json_encode($config));

        $imported = Blink::once($blink, function () use ($config) {
            if (! $fieldset = FieldsetRepository::find($config['import'])) {
                throw new FieldsetNotFoundException($config['import']);
            }

            $fields = $fieldset->fields()->all();

            if ($overrides = $config['config'] ?? null) {
                $fields = $fields->map(function ($field, $handle) use ($overrides) {
                    return $field->setConfig(array_merge($field->config(), $overrides[$handle] ?? []));
                });
            }

            if ($prefix = Arr::get($config, 'prefix')) {
                $fields = $fields->mapWithKeys(function ($field) use ($prefix) {
                    $field = clone $field;
                    $handle = $prefix.$field->handle();
                    $prefix = $prefix.$field->prefix();

                    return [$handle => $field->setHandle($handle)->setPrefix($prefix)];
                });
            }

            return $fields;
        })->map(function ($field) {
            return new FormField($field->handle(), $field->config());
        })->all();

        $recursion->pop();

        return $imported;
    }
}
