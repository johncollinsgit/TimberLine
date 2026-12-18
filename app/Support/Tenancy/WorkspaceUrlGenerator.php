<?php

namespace App\Support\Tenancy;

use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Arr;

/** Carry the resolved workspace through Laravel links, action URLs and redirects. */
final class WorkspaceUrlGenerator extends UrlGenerator
{
    public function toRoute($route, $parameters, $absolute)
    {
        $context = $this->request->attributes;
        if ($context->get('multiple_workspaces') && $context->get('current_tenant_id')
            && in_array('tenant.access', $route->middleware(), true)) {
            $parameters = Arr::wrap($parameters);
            if (! isset($parameters['tenant']) && ! isset($parameters['tenant_id'])
                && ! in_array('tenant', $route->parameterNames(), true)) {
                $parameters['tenant_id'] = $context->get('current_tenant_id');
            }
        }

        return parent::toRoute($route, $parameters, $absolute);
    }
}
