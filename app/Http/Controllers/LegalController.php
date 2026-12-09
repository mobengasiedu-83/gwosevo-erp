<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Settings;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Serves the two public legal documents. The wording is maintained in
 * docs/legal so the same file feeds the in-app page, the repository review
 * trail and any printed copy. Nothing here is authenticated: applicants,
 * landing-page visitors and staff all need to be able to read the policy
 * before they submit anything.
 */
class LegalController extends Controller
{
    private const DOCUMENTS = [
        'privacy-policy' => [
            'title' => 'Privacy policy',
            'description' => 'What the ERP records about staff, candidates, customers and visitors, why it is recorded, how it is protected and how long it is kept.',
            'file' => 'docs/legal/privacy-policy.md',
        ],
        'terms-of-service' => [
            'title' => 'Terms of service',
            'description' => 'The rules that govern authorized use of the staff workspace, integrations, organization data and accounts.',
            'file' => 'docs/legal/terms-of-service.md',
        ],
    ];

    public function privacy()
    {
        return $this->render('privacy-policy');
    }

    public function terms()
    {
        return $this->render('terms-of-service');
    }

    private function render(string $document)
    {
        $config = self::DOCUMENTS[$document];
        $path = base_path($config['file']);
        abort_unless(is_file($path), 404);

        $markdown = $this->substitute((string) file_get_contents($path), $path);

        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'apply_id_to_heading' => true,
                'insert' => 'none',
                'id_prefix' => '',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new HeadingPermalinkExtension());
        $environment->addExtension(new TableExtension());
        $html = (string) (new MarkdownConverter($environment))->convert($markdown);
        $html = preg_replace('/<table>(.*?)<\/table>/s', '<div class="legal-table-scroll"><table>$1</table></div>', $html) ?? $html;

        return view('legal.show', [
            'document' => $document,
            'title' => $config['title'],
            'description' => $config['description'],
            'html' => $html,
            'updated' => date('j F Y', (int) filemtime($path)),
            'contents' => $this->contents($markdown, $environment),
            'documents' => $this->documents(),
        ]);
    }

    /**
     * Replace the maintained placeholders with live configuration so the text
     * never quotes a company name or contact address that has since changed.
     */
    private function substitute(string $markdown, string $path): string
    {
        $settings = app(Settings::class);
        $company = trim((string) $settings->get('company_name')) ?: 'GWO SEVO ERP';
        $email = trim((string) $settings->get('company_email'));

        return strtr($markdown, [
            '{{company}}' => $company,
            '{{application_url}}' => rtrim((string) config('app.url'), '/'),
            '{{contact}}' => $email !== '' ? $email : 'your organization administrator',
            '{{document_updated}}' => date('j F Y', (int) filemtime($path)),
        ]);
    }

    private function documents(): array
    {
        return [
            'privacy-policy' => ['label' => 'Privacy policy', 'url' => route('legal.privacy')],
            'terms-of-service' => ['label' => 'Terms of service', 'url' => route('legal.terms')],
        ];
    }

    private function contents(string $markdown, Environment $environment): array
    {
        preg_match_all('/^(#{2,3})\s+(.+)$/m', $markdown, $matches, PREG_SET_ORDER);

        return array_map(function (array $match) use ($environment) {
            $label = trim(preg_replace('/[`*_~]/', '', $match[2]));

            return [
                'label' => $label,
                'id' => $environment->getSlugNormalizer()->normalize($label),
                'level' => strlen($match[1]),
            ];
        }, $matches);
    }
}
