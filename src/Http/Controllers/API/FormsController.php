<?php

namespace Statamic\Http\Controllers\API;

use Statamic\Facades\Form;
use Statamic\Http\Resources\API\FormResource;

class FormsController extends ApiController
{
    protected $resourceConfigKey = 'forms';
    protected $routeResourceKey = 'form';

    public function index()
    {
        $this->abortIfDisabled();

        return app(FormResource::class)::collection(
            $this->filterAllowedResources(Form::all())->map(fn ($form) => $this->inRequestedSite($form))
        );
    }

    public function show($form)
    {
        $this->abortIfDisabled();

        return app(FormResource::class)::make($this->inRequestedSite($form));
    }

    private function inRequestedSite($form)
    {
        return is_string($site = request('site')) ? $form->in($site) : $form;
    }
}
