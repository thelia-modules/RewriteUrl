<?php
/*************************************************************************************/
/*      This file is part of the RewriteUrl module for Thelia.                       */
/*                                                                                   */
/*      Copyright (c) OpenStudio                                                     */
/*      email : dev@thelia.net                                                       */
/*      web : http://www.thelia.net                                                  */
/*                                                                                   */
/*      For the full copyright and license information, please view the LICENSE.txt  */
/*      file that was distributed with this source code.                             */
/*************************************************************************************/

namespace RewriteUrl;

use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use RewriteUrl\Model\RewriteurlRuleQuery;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\Finder\Finder;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Map\RewritingUrlTableMap;
use Thelia\Model\RewritingUrl;
use Thelia\Model\RewritingUrlQuery;
use Thelia\Module\BaseModule;
use Thelia\Core\Install\Database;

/**
 * Class RewriteUrl
 * @package RewriteUrl
 * @author Vincent Lopes <vlopes@openstudio.fr>
 * @author Gilles Bourgeat <gbourgeat@openstudio.fr>
 */
class RewriteUrl extends BaseModule
{
    /** @var string */
    const MODULE_DOMAIN = "rewriteurl";

    /** @var string */
    const MODULE_NAME = "rewriteurl";

    /* @var string */
    const UPDATE_PATH = __DIR__ . DS . 'Config' . DS . 'update';

    /** @static null|array */
    static protected $unknownSources;


    public function preActivation(?ConnectionInterface $con = null): bool
    {
        if (!$this->getConfigValue('is_initialized', false)) {
            $database = new Database($con);

            $database->insertSql(null, array(__DIR__ . '/Config/TheliaMain.sql'));

            $this->setConfigValue('is_initialized', true);
        }

        return true;
    }

    /**
     * @param string $currentVersion
     * @param string $newVersion
     * @param ConnectionInterface $con
     * @throws \Exception
     * @throws \Propel\Runtime\Exception\PropelException
     * @since 1.2.3
     */
    public function update($currentVersion, $newVersion, ?ConnectionInterface $con = null): void
    {
        $finder = (new Finder())->files()->name('#.*?\.sql#')->sortByName()->in(self::UPDATE_PATH);

        $database = new Database($con);

        /** @var \Symfony\Component\Finder\SplFileInfo $updateSQLFile */
        foreach ($finder as $updateSQLFile) {
            if (version_compare($currentVersion, str_replace('.sql', '', $updateSQLFile->getFilename()), '<')) {
                $database->insertSql(null, [$updateSQLFile->getPathname()]);
            }
        }

        $this->ensureErrorUrlSourceIndex($con ?? Propel::getConnection(RewritingUrlTableMap::DATABASE_NAME));

        /*
         * Fix for urls that redirect on itself
         */
        $urls = RewritingUrlQuery::create()
            ->where(RewritingUrlTableMap::COL_ID . " = " . RewritingUrlTableMap::COL_REDIRECTED)
            ->find();

        /** @var RewritingUrl $url */
        foreach ($urls as $url) {
            $parent = RewritingUrlQuery::create()
                ->filterByView($url->getView())
                ->filterByViewId($url->getViewId())
                ->filterByViewLocale($url->getViewLocale())
                ->filterByRedirected(null)
                ->findOne();

            $url->setRedirected(($parent === null) ? null : $parent->getId())->save();
        }
    }

    /**
     * Indexes rewriteurl_error_url.url_source, which is read on every 404.
     *
     * Plain SQL cannot do it twice: MySQL has no ADD INDEX IF NOT EXISTS, and an index
     * created by hand has a name of its own. So the table is asked whether any index
     * already starts with url_source, whatever its name, before one is added.
     */
    private function ensureErrorUrlSourceIndex(ConnectionInterface $con): void
    {
        $statement = $con->prepare(
            'SELECT 1 FROM information_schema.STATISTICS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
            . ' AND COLUMN_NAME = :column AND SEQ_IN_INDEX = 1 LIMIT 1'
        );
        $statement->execute([':table' => 'rewriteurl_error_url', ':column' => 'url_source']);

        if (false !== $statement->fetchColumn()) {
            return;
        }

        $con->exec(
            'ALTER TABLE `rewriteurl_error_url`'
            . ' ADD INDEX `idx_rewriteurl_error_url_url_source` (`url_source`(255))'
        );
    }

    /**
     * @return array|null
     */
    public static function getUnknownSources(): ?array
    {
        if (static::$unknownSources === null) {
            static::$unknownSources = [];
            if (null !== $config = ConfigQuery::read('obsolete_rewriten_url_view', null)) {
                static::$unknownSources[] = $config;
            }
        }
        return static::$unknownSources;
    }

    /**
     * Defines how services are loaded in your modules.
     */
    public static function configureServices(ServicesConfigurator $servicesConfigurator): void
    {
        $servicesConfigurator->load(self::getModuleCode() . '\\', __DIR__)
            ->exclude([__DIR__ . '/I18n/*', __DIR__ . '/Tests/*'])
            ->autowire(true)
            ->autoconfigure(true);
    }
}
