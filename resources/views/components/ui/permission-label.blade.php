@props(['name'])
@php
$categoryPermissions = [
    'integrations.category.lead_capture.view' => 'View lead capture connectors',
    'integrations.category.lead_capture.manage' => 'Manage lead capture connectors',
    'integrations.category.crm_import.view' => 'View CRM import connectors',
    'integrations.category.crm_import.manage' => 'Manage CRM import connectors',
    'integrations.category.analytics.view' => 'View analytics connectors',
    'integrations.category.analytics.manage' => 'Manage analytics connectors',
    'integrations.category.platform_api.view' => 'View platform and API connectors',
    'integrations.category.platform_api.manage' => 'Manage platform and API connectors',
];
[$domain, $action] = array_pad(explode('.', $name, 2), 2, '');
$action = $action === 'update' ? 'edit' : $action;
@endphp
{{ $categoryPermissions[$name] ?? ucfirst(str_replace('_', ' ', $action)).' '.str_replace('_', ' ', $domain) }}
