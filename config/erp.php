<?php

return [
    'modules' => [
        'administration' => ['name' => '01 · System Administration & Configuration', 'available' => true, 'required' => true],
        'identity' => ['name' => '02 · Identity, Users, Roles & Permissions', 'available' => true, 'required' => true],
        'organization' => ['name' => '03 · Organization, Departments & Branches', 'available' => true, 'required' => true],
        'crm' => ['name' => '04 · CRM & Lead Management', 'available' => true, 'required' => false],
        'sales' => ['name' => '05 · Sales Pipeline & Opportunities', 'available' => true, 'required' => false],
        'contracts' => ['name' => '06 · Quotations, Contracts & Client Onboarding', 'available' => true, 'required' => false],
        'contact_centre' => ['name' => '07 · Contact Centre & VitalPBX', 'available' => true],
        'support' => ['name' => '08 · Customer Support & Ticketing', 'available' => true],
        'sms' => ['name' => '09 · SMS & Communication Management', 'available' => true],
        'marketing' => ['name' => '10 · Marketing, Campaigns & Lead Generation', 'available' => true],
        'social_media' => ['name' => '03 · Social Media Management', 'available' => true],
        'commercial' => ['name' => '04 · Commercial & Sales', 'available' => true],
        'hr' => ['name' => '11 · Human Resources & Employee Records', 'available' => true],
        'recruitment' => ['name' => '12 · Recruitment & Assessments', 'available' => true],
        'performance' => ['name' => '13 · Performance Management & Appraisals', 'available' => true],
        'attendance' => ['name' => '14 · Attendance, Leave & Employee Self-Service', 'available' => true],
        'projects' => ['name' => '15 · Projects, Tasks & Team Productivity', 'available' => true],
        'finance' => ['name' => '16 · Finance, Invoicing & Revenue Management', 'available' => true],
        'procurement' => ['name' => '17 · Procurement, Assets & Inventory', 'available' => true],
        'knowledge' => ['name' => '18 · Knowledge Bank & AI Search', 'available' => true],
        'reports' => ['name' => '19 · Reports, Dashboards & Business Intelligence', 'available' => true],
        'automation' => ['name' => '20 · Notifications, Approvals & Automation', 'available' => true],
        'integrations' => ['name' => '21 · Integration & API Management', 'available' => true],
        'security' => ['name' => '22 · Security, Audit, Backup & Monitoring', 'available' => true],
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature flags
    |--------------------------------------------------------------------------
    |
    | Rollout flags for phased work. A flag defaults to on so an existing
    | installation keeps the behaviour it had before the flag existed; set the
    | environment value to false to hide a phase without reverting a deploy.
    |
    */
    'features' => [
        // Phase 1 of the GA4 core work: property mapping, product/date filters,
        // exact-period reporting, realtime and product comparison.
        'marketing_analytics_core' => (bool) env('MARKETING_ANALYTICS_CORE', true),
    ],
];
