<?php

declare(strict_types=1);

namespace RewriteUrl\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use RewriteUrl\Model\RewriteurlErrorUrl;
use RewriteUrl\Model\RewriteurlErrorUrlQuery;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\Currency;
use Thelia\Model\RewritingUrl;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * What an administrator reads on the redirections of a product and in the list of the 404 errors.
 */
final class RedirectionScreensTest extends WebIntegrationTestCase
{
    private const ERRORS_URL = '/admin/module/RewriteUrl/manageErrorUrl';

    private ?AdminSessionInjector $injector = null;

    protected function tearDown(): void
    {
        $this->injector?->clear();

        parent::tearDown();
    }

    public function testTheRedirectionShowsTheAddressItLeadsTo(): void
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $product = $factory->product($factory->category(), $factory->taxRule(), Currency::getDefaultCurrency());

        $target = $this->rewrittenUrl('rewriteurl-test-target.html', $product->getId());
        $this->rewrittenUrl('rewriteurl-test-former.html', $product->getId(), $target->getId());

        $this->signIn();
        $this->client->request('GET', '/admin/products/update?product_id='.$product->getId().'&current_tab=seo');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $row = $this->client->getCrawler()->filter('tr')->reduce(
            static fn ($node): bool => str_contains($node->text(), '/rewriteurl-test-former.html'),
        );

        self::assertSame(1, $row->count());
        self::assertStringContainsString('/rewriteurl-test-target.html', $row->text());
        self::assertStringNotContainsString('/'.$target->getId(), $row->text());
    }

    public function testTheListCutsTheUserAgentAndKeepsItInATooltip(): void
    {
        $userAgent = 'Mozilla/5.0 "quoted" <b>agent</b> '.str_repeat('long ', 40).'end';
        (new RewriteurlErrorUrl())
            ->setUrlSource('/rewriteurl-test-missing')
            ->setUserAgent($userAgent)
            ->setCount(1)
            ->save();

        $this->signIn();
        $this->client->request('GET', self::ERRORS_URL.'?search=rewriteurl-test-missing');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $cell = $this->client->getCrawler()->filter('td .text-truncate');

        self::assertSame(1, $cell->count());
        self::assertSame($userAgent, $cell->attr('title'));
        self::assertSame($userAgent, $cell->text(), 'the value is escaped, not read as markup');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function missingPages(): iterable
    {
        yield 'a page of the shop' => ['/rewriteurl-test-old-page.html', true];
        yield 'a page whose name starts like the back office' => ['/administration-rewriteurl-test.html', true];
        yield 'a page whose name starts like the API' => ['/api-rewriteurl-test', true];
        yield 'the back office' => ['/admin/rewriteurl-test-missing', false];
        yield 'the back office, percent-encoded' => ['/%61dmin/rewriteurl-test-missing', false];
        yield 'the API' => ['/api/rewriteurl-test-missing', false];
    }

    #[DataProvider('missingPages')]
    public function testOnlyThePagesOfTheShopAreRecorded(string $path, bool $recorded): void
    {
        // The back office sends a visitor to its login page before it looks for the page.
        $this->signIn();
        $this->client->request('GET', $path);

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame($recorded ? 1 : 0, RewriteurlErrorUrlQuery::create()->filterByUrlSource($path)->count());
    }

    private function rewrittenUrl(string $url, int $productId, ?int $redirected = null): RewritingUrl
    {
        $rewritingUrl = (new RewritingUrl())
            ->setUrl($url)
            ->setView('product')
            ->setViewId((string) $productId)
            ->setViewLocale('en_US')
            ->setRedirected($redirected);
        $rewritingUrl->save();

        return $rewritingUrl;
    }

    private function signIn(): void
    {
        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);

        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }
}
