<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Theme\Model\Theme;

use Magento\Framework\Component\ComponentRegistrar;

class RegistrationTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var \Magento\Theme\Model\Theme\Registration
     */
    protected $_model;

    /**
     * @var \Magento\Theme\Model\Theme
     */
    protected $_theme;

    public static function setUpBeforeClass(): void
    {
        ComponentRegistrar::register(
            ComponentRegistrar::THEME,
            'frontend/Test/test_theme',
            dirname(__DIR__) . '/_files/design/frontend/Test/test_theme'
        );
    }

    /**
     * Initialize base models
     */
    protected function setUp(): void
    {
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        $objectManager->get(\Magento\Framework\App\AreaList::class)
            ->getArea(\Magento\Backend\App\Area\FrontNameResolver::AREA_CODE)
            ->load(\Magento\Framework\App\Area::PART_CONFIG);

        $objectManager->get(\Magento\Framework\App\State::class)
            ->setAreaCode(\Magento\Backend\App\Area\FrontNameResolver::AREA_CODE);
        $this->_theme = $objectManager
            ->create(\Magento\Framework\View\Design\ThemeInterface::class);
        $this->_model = $objectManager
            ->create(\Magento\Theme\Model\Theme\Registration::class);
    }

    /**
     * Register themes
     * Use this method only with database isolation
     *
     * @return \Magento\Theme\Model\Theme\RegistrationTest
     */
    protected function registerThemes()
    {
        $this->_model->register();
        return $this;
    }

    /**
     * Use this method only with database isolation
     *
     * @return \Magento\Theme\Model\Theme
     */
    protected function _getTestTheme()
    {
        $theme = $this->_theme->getCollection()->getThemeByFullPath(
            implode(\Magento\Framework\View\Design\ThemeInterface::PATH_SEPARATOR, ['frontend', 'Test/test_theme'])
        );
        $this->assertNotEmpty($theme->getId());
        return $theme;
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testVirtualByVirtualRelation()
    {
        $this->registerThemes();
        $theme = $this->_getTestTheme();

        $virtualTheme = clone $this->_theme;
        $virtualTheme->setData($theme->getData())->setId(null);
        $virtualTheme->setType(\Magento\Framework\View\Design\ThemeInterface::TYPE_VIRTUAL)->save();

        $subVirtualTheme = clone $this->_theme;
        $subVirtualTheme->setData($theme->getData())->setId(null);
        $subVirtualTheme->setParentId(
            $virtualTheme->getId()
        )->setType(
            \Magento\Framework\View\Design\ThemeInterface::TYPE_VIRTUAL
        )->save();

        $this->registerThemes();
        $parentId = $subVirtualTheme->getParentId();
        $subVirtualTheme->load($subVirtualTheme->getId());
        $this->assertNotEquals($parentId, $subVirtualTheme->getParentId());
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testPhysicalThemeElimination()
    {
        $this->registerThemes();
        $theme = $this->_getTestTheme();

        $testTheme = clone $this->_theme;
        $testTheme->setData($theme->getData())->setThemePath('empty')->setId(null);
        $testTheme->setType(\Magento\Framework\View\Design\ThemeInterface::TYPE_PHYSICAL)->save();

        $this->registerThemes();
        $testTheme->load($testTheme->getId());
        $this->assertNotEquals(
            (int)$testTheme->getType(),
            \Magento\Framework\View\Design\ThemeInterface::TYPE_PHYSICAL
        );
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testRegister()
    {
        $this->registerThemes();
        $themePath = implode(
            \Magento\Framework\View\Design\ThemeInterface::PATH_SEPARATOR,
            ['frontend', 'Test/test_theme']
        );
        $theme = $this->_model->getThemeFromDb($themePath);
        $this->assertEquals($themePath, $theme->getFullPath());
    }

    /**
     * A theme that became virtual while its files were missing is physical again once the files are back
     *
     * @magentoDbIsolation enabled
     */
    public function testVirtualThemeFoundInFilesystemBecomesPhysical()
    {
        $this->registerThemePackages(['restored_base']);
        $theme = $this->getRestoredTheme('restored_base');

        // What register() does to a physical theme when its files are missing.
        $theme->setType(\Magento\Framework\View\Design\ThemeInterface::TYPE_VIRTUAL)->save();

        $this->registerThemePackages(['restored_base']);
        $theme = $this->getRestoredTheme('restored_base');
        $this->assertSame(\Magento\Framework\View\Design\ThemeInterface::TYPE_PHYSICAL, (int)$theme->getType());
    }

    /**
     * A theme whose files are back before the files of its parent gets that parent once it is back as well
     *
     * @magentoDbIsolation enabled
     */
    public function testThemeRestoredBeforeItsParentGetsItsParentBack()
    {
        $this->registerThemePackages(['restored_base', 'restored_parent', 'restored_child']);
        $baseId = $this->getRestoredTheme('restored_base')->getId();
        $parentId = $this->getRestoredTheme('restored_parent')->getId();
        $this->assertEquals($parentId, $this->getRestoredTheme('restored_child')->getParentId());

        // The first registration makes both themes virtual, the second one gives the child a physical ascendant.
        $this->registerThemePackages(['restored_base']);
        $this->registerThemePackages(['restored_base']);
        $this->assertEquals($baseId, $this->getRestoredTheme('restored_child')->getParentId());

        $this->registerThemePackages(['restored_base', 'restored_child']);
        $this->assertSame(
            \Magento\Framework\View\Design\ThemeInterface::TYPE_VIRTUAL,
            (int)$this->getRestoredTheme('restored_child')->getType()
        );

        $this->registerThemePackages(['restored_base', 'restored_parent', 'restored_child']);
        foreach (['restored_child' => $parentId, 'restored_parent' => $baseId] as $name => $expectedParentId) {
            $theme = $this->getRestoredTheme($name);
            $this->assertSame(
                \Magento\Framework\View\Design\ThemeInterface::TYPE_PHYSICAL,
                (int)$theme->getType()
            );
            $this->assertEquals($expectedParentId, $theme->getParentId());
        }
    }

    /**
     * Register the themes as if only the given ones were in the file system
     *
     * @param string[] $names
     * @return void
     */
    private function registerThemePackages(array $names): void
    {
        $themePackages = [];
        foreach ($names as $name) {
            $themePackages[] = new \Magento\Framework\View\Design\Theme\ThemePackage(
                'frontend/Test/' . $name,
                dirname(__DIR__) . '/_files/design/frontend/Test/' . $name
            );
        }
        $themePackageList = $this->createMock(\Magento\Framework\View\Design\Theme\ThemePackageList::class);
        $themePackageList->method('getThemes')->willReturn($themePackages);
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        $objectManager->create(
            \Magento\Theme\Model\Theme\Registration::class,
            [
                'filesystemCollection' => $objectManager->create(
                    \Magento\Theme\Model\Theme\Data\Collection::class,
                    ['themePackageList' => $themePackageList]
                )
            ]
        )->register();
    }

    /**
     * Get a theme of the restore test from the database
     *
     * @param string $name
     * @return \Magento\Framework\View\Design\ThemeInterface
     */
    private function getRestoredTheme(string $name): \Magento\Framework\View\Design\ThemeInterface
    {
        $theme = $this->_model->getThemeFromDb('frontend/Test/' . $name);
        $this->assertNotEmpty($theme->getId());

        return $theme;
    }
}
