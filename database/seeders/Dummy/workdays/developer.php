<?php

declare(strict_types=1);

return [
    [
        ['events' => [
            ['09:00', 'calendar_event_started', 'Daily stand-up', 15],
        ]],
        ['customer' => 0, 'ticket' => 'WEB-142', 'repository' => 'webshop', 'events' => [
            ['09:22', 'browser_focus', 'WEB-142 Checkout with iDEAL fails on mobile - Jira', 4],
            ['09:38', 'claude_prompt_submitted', 'webshop: iDEAL redirect lost on mobile'],
            ['09:41', 'branch_created', 'Created branch bugfix/WEB-142-ideal-on-mobile'],
            ['09:52', 'claude_prompt_submitted', 'webshop: iDEAL redirect lost on mobile'],
            ['10:07', 'commit_created', 'test: demonstrate the lost iDEAL redirect'],
            ['10:21', 'claude_prompt_submitted', 'webshop: iDEAL redirect lost on mobile'],
            ['10:34', 'commit_created', 'fix: keep the session when iDEAL returns to the shop'],
            ['10:38', 'pr_opened', 'fix: keep the session when iDEAL returns to the shop'],
            ['15:40', 'pr_merged', 'fix: keep the session when iDEAL returns to the shop'],
        ]],
        ['customer' => 1, 'ticket' => 'PLAN-38', 'repository' => 'planning-api', 'events' => [
            ['11:02', 'browser_focus', 'PLAN-38 Export the planning to Excel - Jira', 6],
            ['11:20', 'branch_created', 'Created branch feature/PLAN-38-planning-export'],
            ['11:31', 'claude_prompt_submitted', 'planning-api: Excel export of the planning'],
            ['11:45', 'commit_created', 'feat: export the planning of a week to Excel'],
            ['12:04', 'claude_prompt_submitted', 'planning-api: Excel export of the planning'],
            ['13:15', 'claude_prompt_submitted', 'planning-api: Excel export of the planning'],
            ['13:29', 'commit_created', 'feat: export one row per employee and day'],
        ]],
        ['customer' => 2, 'events' => [
            ['14:00', 'calendar_event_started', 'Weekly progress meeting', 45],
            ['14:48', 'browser_focus', 'Roadmap customer portal - Confluence', 7],
        ]],
    ],
    [
        ['events' => [
            ['09:00', 'calendar_event_started', 'Daily stand-up', 15],
        ]],
        ['customer' => 1, 'ticket' => 'PLAN-38', 'repository' => 'planning-api', 'events' => [
            ['09:30', 'claude_prompt_submitted', 'planning-api: Excel export of the planning'],
            ['09:43', 'commit_created', 'test: cover the planning export'],
            ['09:55', 'pr_opened', 'feat: export the planning to Excel'],
            ['11:40', 'pr_commented', 'feat: export the planning to Excel'],
            ['11:52', 'commit_created', 'refactor: name the columns of the export in one place'],
        ]],
        ['customer' => 2, 'ticket' => 'PORTAL-23', 'repository' => 'customer-portal', 'events' => [
            ['10:12', 'browser_focus', 'PORTAL-23 Invite colleagues to the portal - Jira', 5],
            ['10:29', 'claude_prompt_submitted', 'customer-portal: Invite colleagues by email'],
            ['10:33', 'branch_created', 'Created branch feature/PORTAL-23-invite-colleagues'],
            ['10:46', 'claude_prompt_submitted', 'customer-portal: Invite colleagues by email'],
            ['10:59', 'commit_created', 'feat: invite a colleague by email'],
            ['11:12', 'claude_prompt_submitted', 'customer-portal: Invite colleagues by email'],
            ['13:10', 'claude_prompt_submitted', 'customer-portal: Invite colleagues by email'],
            ['13:24', 'commit_created', 'feat: let an invitation expire after a week'],
            ['13:37', 'pr_opened', 'feat: invite colleagues to the portal'],
        ]],
        ['customer' => 0, 'repository' => 'webshop', 'events' => [
            ['15:05', 'browser_focus', 'chore: upgrade to PHP 8.4 · Pull Request #87 · webshop', 12],
            ['15:18', 'pr_approved', 'chore: upgrade to PHP 8.4'],
            ['15:21', 'browser_focus', 'webshop · production › Deployments', 4],
        ]],
    ],
    [
        ['events' => [
            ['09:00', 'calendar_event_started', 'Daily stand-up', 15],
            ['11:00', 'calendar_event_started', 'Sprint planning', 60],
        ]],
        ['customer' => 2, 'ticket' => 'PORTAL-23', 'repository' => 'customer-portal', 'events' => [
            ['09:34', 'pr_changes_requested', 'feat: invite colleagues to the portal'],
            ['09:46', 'claude_prompt_submitted', 'customer-portal: Invite colleagues by email'],
            ['09:58', 'commit_created', 'fix: refuse an invitation that was already accepted'],
            ['10:11', 'pr_merged', 'feat: invite colleagues to the portal'],
        ]],
        ['customer' => 0, 'ticket' => 'WEB-157', 'repository' => 'webshop', 'events' => [
            ['13:04', 'browser_focus', 'WEB-157 Product page loads slowly - Jira', 8],
            ['13:25', 'claude_prompt_submitted', 'webshop: Find the slow queries of the product page'],
            ['13:28', 'branch_created', 'Created branch feature/WEB-157-faster-product-page'],
            ['13:40', 'claude_prompt_submitted', 'webshop: Find the slow queries of the product page'],
            ['13:54', 'commit_created', 'perf: load the prices of all variants in one query'],
            ['14:08', 'claude_prompt_submitted', 'webshop: Find the slow queries of the product page'],
            ['14:22', 'commit_created', 'perf: cache the stock of a product for a minute'],
            ['14:31', 'browser_focus', 'webshop · Performance - Sentry', 9],
            ['14:49', 'pr_opened', 'perf: load the product page in under a second'],
        ]],
        ['customer' => 1, 'events' => [
            ['15:30', 'calendar_event_started', 'Demo of the planning export', 30],
        ]],
    ],
    [
        ['events' => [
            ['09:00', 'calendar_event_started', 'Daily stand-up', 15],
        ]],
        ['customer' => 1, 'ticket' => 'PLAN-41', 'repository' => 'planning-api', 'events' => [
            ['09:24', 'browser_focus', 'PLAN-41 Wrong week number around New Year - Jira', 5],
            ['09:41', 'claude_prompt_submitted', 'planning-api: Week number around New Year'],
            ['09:44', 'branch_created', 'Created branch bugfix/PLAN-41-week-number'],
            ['09:56', 'commit_created', 'fix: use the ISO year with the ISO week number'],
            ['10:03', 'pr_opened', 'fix: use the ISO year with the ISO week number'],
            ['12:40', 'pr_merged', 'fix: use the ISO year with the ISO week number'],
        ]],
        ['customer' => 0, 'ticket' => 'WEB-157', 'repository' => 'webshop', 'events' => [
            ['10:26', 'claude_prompt_submitted', 'webshop: Find the slow queries of the product page'],
            ['10:39', 'commit_created', 'test: guard the number of queries of the product page'],
            ['10:52', 'claude_prompt_submitted', 'webshop: Find the slow queries of the product page'],
            ['11:06', 'pr_merged', 'perf: load the product page in under a second'],
            ['11:10', 'browser_focus', 'webshop · production › Deployment details', 6],
        ]],
        ['events' => [
            ['14:00', 'calendar_event_started', 'Refinement', 60],
        ]],
        ['customer' => 2, 'ticket' => 'PORTAL-29', 'repository' => 'customer-portal', 'events' => [
            ['15:38', 'claude_prompt_submitted', 'customer-portal: Download invoices as PDF'],
            ['15:42', 'branch_created', 'Created branch feature/PORTAL-29-download-invoices'],
            ['15:55', 'claude_prompt_submitted', 'customer-portal: Download invoices as PDF'],
            ['16:09', 'commit_created', 'feat: download an invoice as PDF'],
        ]],
    ],
    [
        ['events' => [
            ['09:00', 'calendar_event_started', 'Daily stand-up', 15],
        ]],
        ['customer' => 2, 'ticket' => 'PORTAL-29', 'repository' => 'customer-portal', 'events' => [
            ['09:33', 'claude_prompt_submitted', 'customer-portal: Download invoices as PDF'],
            ['09:47', 'commit_created', 'feat: show the status of an invoice'],
            ['10:01', 'claude_prompt_submitted', 'customer-portal: Download invoices as PDF'],
            ['10:15', 'commit_created', 'test: refuse the invoice of another customer'],
            ['10:22', 'pr_opened', 'feat: download invoices as PDF'],
            ['14:35', 'pr_commented', 'feat: download invoices as PDF'],
            ['14:47', 'commit_created', 'fix: name the PDF after the invoice number'],
        ]],
        ['customer' => 0, 'ticket' => 'WEB-163', 'repository' => 'webshop', 'events' => [
            ['10:48', 'browser_focus', 'WEB-163 Discount codes per customer group - Jira', 7],
            ['11:06', 'claude_prompt_submitted', 'webshop: Discount codes per customer group'],
            ['11:10', 'branch_created', 'Created branch feature/WEB-163-discount-codes'],
            ['11:23', 'claude_prompt_submitted', 'webshop: Discount codes per customer group'],
            ['11:37', 'commit_created', 'feat: limit a discount code to a customer group'],
            ['13:12', 'claude_prompt_submitted', 'webshop: Discount codes per customer group'],
            ['13:26', 'commit_created', 'feat: explain why a discount code is refused'],
        ]],
        ['customer' => 1, 'repository' => 'planning-api', 'events' => [
            ['15:10', 'browser_focus', 'feat: copy a planning to next week · Pull Request #54 · planning-api', 9],
            ['15:20', 'pr_approved', 'feat: copy a planning to next week'],
            ['16:00', 'calendar_event_started', 'Support call planning', 30],
        ]],
    ],
];
