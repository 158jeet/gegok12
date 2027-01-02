<?php

namespace Tests\\Feature;

use Illuminate\\Support\\Facades\\File;
use Tests\\TestCase;

class TagoreBladeContractTest extends TestCase
{
    public function test_feedback_conversation_renders_both_parent_and_school_messages(): void
    {
        $details = File::get(resource_path('views/admin/feedbacks/details.blade.php'));

        $this->assertStringContainsString('@foreach($messages as $message)', $details);
        $this->assertStringContainsString('Tagore school team', $details);
        $this->assertStringContainsString('Parent / guardian', $details);
        $this->assertStringNotContainsString('@if ($message->feedback->parent_id == $message->user_id)', $details);
    }

    public function test_admin_feedback_views_escape_user_submitted_message_content(): void
    {
        $list = File::get(resource_path('views/admin/feedbacks/list.blade.php'));
        $details = File::get(resource_path('views/admin/feedbacks/details.blade.php'));

        $this->assertStringNotContainsString('{!! str_limit($feedback->feedbackMessage->first()->message', $list);
        $this->assertStringNotContainsString('{!! $message->message !!}', $details);
        $this->assertStringContainsString('$messageText = $firstMessage?->message ?? \'No message content\';', $list);
        $this->assertStringContainsString('{{ \\Illuminate\\Support\\Str::limit($messageText, 90', $list);
        $this->assertStringContainsString('{{ $message->message }}', $details);
    }

    public function test_tagore_layout_does_not_block_navigation_on_third_party_assets(): void
    {
        $layout = File::get(resource_path('views/layouts/app.blade.php'));
        $this->assertStringContainsString('media="print" onload="this.media=', $layout);
        $this->assertStringContainsString("this.media='all'", $layout);
        $this->assertStringContainsString("@if(!request()->is('tagore/*'))
        <livewire:styles>
        @endif", $layout);
        $this->assertStringContainsString("@if(!request()->is('tagore/*'))
        <livewire:scripts>", $layout);
        $this->assertStringContainsString('livewire-alert.js', $layout);
        $this->assertStringContainsString("@if(!request()->is('tagore/*'))", $layout);
        $this->assertStringContainsString('async src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"', $layout);
        $this->assertStringContainsString("@if(!request()->is('tagore/*') || request()->is('tagore/cbt*') || request()->is('tagore/fieldwork*'))", $layout);
    }

    public function test_tagore_workspace_uses_one_light_design_system_without_the_legacy_dark_override(): void
    {
        $layout = File::get(resource_path('views/layouts/app.blade.php'));
        $stylesheet = File::get(resource_path('assets/css/tagore-erp.css'));
        $dashboard = File::get(resource_path('views/tagore/dashboard.blade.php'));

        $this->assertStringContainsString('$useTagoreWorkspaceShell = request()->is(\'tagore/*\');', $layout);
        $this->assertStringContainsString("->where('ur.status', 'active')->where('r.status', 'active')", $layout);
        $this->assertStringContainsString('@if($useTagoreWorkspaceShell)', $layout);
        $this->assertStringNotContainsString('tagore-inner-polish.css', $layout);
        $this->assertStringContainsString('--tg-bg:#f4f7fb', $stylesheet);
        $this->assertStringContainsString('html body.tg-app,html body.tagore-ui', $stylesheet);
        $this->assertStringContainsString('body.tagore-ui.tagore-inner', $stylesheet);
        $this->assertStringContainsString('body.tagore-workspace #app>main>.sidebar', $stylesheet);
        $this->assertStringContainsString('body.tagore-workspace #app>main>.tagore-content', $stylesheet);
        $this->assertStringContainsString('Institution comparison', $dashboard);
        $this->assertStringContainsString('<details class="tg-card tg-details"', $dashboard);
        $this->assertStringContainsString('Audits verified', $dashboard);
    }

    public function test_tagore_blade_views_have_safe_form_and_route_contracts(): void
    {
        $files = File::allFiles(resource_path('views/tagore'));

        $this->assertNotEmpty($files, 'Expected Tagore Blade views to exist.');

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = File::get($file->getPathname());

            preg_match_all(
                '/<form\\b(?<attrs>[^>]*)>(?<body>[\\s\\S]*?)<\\/form>/i',
                $contents,
                $forms,
                PREG_SET_ORDER
            );

            foreach ($forms as $form) {
                $method = '';
                if (preg_match('/\\bmethod\\s*=\\s*["\\\']?(post|put|patch|delete)["\\\']?/i', $form['attrs'], $methodMatch)) {
                    $method = strtolower($methodMatch[1]);
                }

                if ($method !== '') {
                    $this->assertStringContainsString(
                        '@csrf',
                        $form['body'],
                        "State-changing form in {$file->getFilename()} must contain @csrf."
                    );
                }
            }

            preg_match_all(
                '/route\\(\\s*["\\\']([^"\\\']+)["\\\']/',
                $contents,
                $routeMatches
            );

            foreach (array_unique($routeMatches[1]) as $routeName) {
                $this->assertNotNull(
                    app('router')->getRoutes()->getByName($routeName),
                    "Blade view {$file->getFilename()} references missing route {$routeName}."
                );
            }

            preg_match_all(
                '/\\bid\\s*=\\s*["\\\']([^"\\\']+)["\\\']/i',
                $contents,
                $idMatches
            );

            $counts = array_count_values($idMatches[1]);
            foreach ($counts as $id => $count) {
                $this->assertSame(
                    1,
                    $count,
                    "Blade view {$file->getFilename()} contains duplicate id={$id}."
                );
            }
        }
    }
}
