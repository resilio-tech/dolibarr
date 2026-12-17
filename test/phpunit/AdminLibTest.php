<?php
/* Copyright (C) 2010 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 *      \file       test/phpunit/AdminLibTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/admin.lib.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class AdminLibTest extends CommonClassTest
{
	/**
	 * @var stdClass Version constant as stored in database before the test
	 */
	private $savedversionlastupgrade;

	/**
	 * @var string[] Temporary migration files written by the test
	 */
	private $migrationfiles = array();

	/**
	 * Save the version constant before each test
	 *
	 * @return	void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->savedversionlastupgrade = $this->fetchVersionLastUpgrade();
	}

	/**
	 * Restore the version constant and remove the temporary migration files after each test
	 *
	 * @return	void
	 */
	protected function tearDown(): void
	{
		global $db;

		dolibarr_set_const($db, 'MAIN_VERSION_LAST_UPGRADE', $this->savedversionlastupgrade->value, 'chaine', 0, $this->savedversionlastupgrade->note, 0);
		foreach ($this->migrationfiles as $file) {
			unlink($file);
		}
		$this->migrationfiles = array();
		parent::tearDown();
	}

	/**
	 * testVersionCompare
	 *
	 * @return	void
	 */
	public function testVersionCompare()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$result = versioncompare(array(3,1,-4), array(3,1,1));
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(-3, $result);
		$result = versioncompare(array(3,1,0), array(3,1,1));
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(-3, $result);
		$result = versioncompare(array(3,1,0), array(3,2,0));
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(-2, $result);
		$result = versioncompare(array(3,1,0), array(3,1,0));
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(0, $result);

		// Upgrade required
		$v1 = '21.0.0-beta'; $v2 = '21.0.0-rc';
		$versioncompared = abs(versioncompare(preg_split('/[\.\-]/', $v1), preg_split('/[\.\-]/', $v2)));
		$upgraderequired = in_array($versioncompared, array(-4, -2, -1, 1, 2, 4));
		$this->assertEquals(true, $upgraderequired, 'Error with v1='.$v1.' v2='.$v2.' versioncompared='.$versioncompared);

		$v1 = '21.0.0-beta'; $v2 = '21.0.0';
		$versioncompared = abs(versioncompare(preg_split('/[\.\-]/', $v1), preg_split('/[\.\-]/', $v2)));
		$upgraderequired = in_array($versioncompared, array(-4, -2, -1, 1, 2, 4));
		$this->assertEquals(true, $upgraderequired, 'Error with v1='.$v1.' v2='.$v2.' versioncompared='.$versioncompared);

		$v1 = '21.1.1'; $v2 = '21.0.1';
		$versioncompared = abs(versioncompare(preg_split('/[\.\-]/', $v1), preg_split('/[\.\-]/', $v2)));
		$upgraderequired = in_array($versioncompared, array(-4, -2, -1, 1, 2, 4));
		$this->assertEquals(true, $upgraderequired, 'Error with v1='.$v1.' v2='.$v2.' versioncompared='.$versioncompared);

		$v1 = '22.0.1'; $v2 = '21.0.1';
		$versioncompared = abs(versioncompare(preg_split('/[\.\-]/', $v1), preg_split('/[\.\-]/', $v2)));
		$upgraderequired = in_array($versioncompared, array(-4, -2, -1, 1, 2, 4));
		$this->assertEquals(true, $upgraderequired, 'Error with v1='.$v1.' v2='.$v2.' versioncompared='.$versioncompared);

		// Upgrade not required
		$v1 = '21.0.0'; $v2 = '21.0.0';
		$versioncompared = abs(versioncompare(preg_split('/[\.\-]/', $v1), preg_split('/[\.\-]/', $v2)));
		$upgraderequired = in_array($versioncompared, array(-4, -2, -1, 1, 2, 4));
		$this->assertEquals(false, $upgraderequired, 'Error with v1='.$v1.' v2='.$v2.' versioncompared='.$versioncompared);

		$v1 = '21.0.1'; $v2 = '21.0.0';
		$versioncompared = abs(versioncompare(preg_split('/[\.\-]/', $v1), preg_split('/[\.\-]/', $v2)));
		$upgraderequired = in_array($versioncompared, array(-4, -2, -1, 1, 2, 4));
		$this->assertEquals(false, $upgraderequired, 'Error with v1='.$v1.' v2='.$v2.' versioncompared='.$versioncompared);

		return $result;
	}

	/**
	 * testIsNewerReleaseOfSameMajorVersion
	 *
	 * @return	void
	 */
	public function testIsNewerReleaseOfSameMajorVersion()
	{
		$this->assertTrue(isNewerReleaseOfSameMajorVersion('24.3.2', '24.4.4'));
		$this->assertTrue(isNewerReleaseOfSameMajorVersion('24.0.4', '24.0.5'));
		$this->assertTrue(isNewerReleaseOfSameMajorVersion('24.0.0-rc', '24.0.0'));
		$this->assertFalse(isNewerReleaseOfSameMajorVersion('24.4.4', '24.4.4'));
		$this->assertFalse(isNewerReleaseOfSameMajorVersion('24.4.4', '24.3.2'));
		$this->assertFalse(isNewerReleaseOfSameMajorVersion('23.0.4', '24.4.4'));
		$this->assertFalse(isNewerReleaseOfSameMajorVersion('24.4.4', '25.0.0'));
	}

	/**
	 * Write a temporary migration file that marks the version constant as replayed after the given requests
	 *
	 * @param	string	$sql	SQL requests to run before the mark
	 * @return	string			Full path of the file
	 */
	private function writeMigrationFile(string $sql): string
	{
		$file = tempnam(sys_get_temp_dir(), 'migration');
		file_put_contents($file, $sql."UPDATE llx_const SET note = 'replayed' WHERE name = 'MAIN_VERSION_LAST_UPGRADE' AND entity = 0;\n");
		$this->migrationfiles[] = $file;
		return $file;
	}

	/**
	 * Return the version constant as stored in database
	 *
	 * @return	stdClass	Object with properties value and note
	 */
	private function fetchVersionLastUpgrade(): stdClass
	{
		global $db;

		$resql = $db->query("SELECT value, note FROM ".MAIN_DB_PREFIX."const WHERE name = 'MAIN_VERSION_LAST_UPGRADE' AND entity = 0");
		return $db->fetch_object($resql);
	}

	/**
	 * testUpgradeDatabaseReplaysTheFileWhenTheClaimIsWon
	 *
	 * @return	void
	 */
	public function testUpgradeDatabaseReplaysTheFileWhenTheClaimIsWon()
	{
		global $conf, $db;

		dolibarr_set_const($db, 'MAIN_VERSION_LAST_UPGRADE', '24.0.1', 'chaine', 0, '', 0);
		$file = $this->writeMigrationFile('');

		$this->assertTrue(upgradeDatabaseToNewerReleaseOfSameMajorVersion($db, '24.0.1', $file));
		$this->assertEquals(DOL_VERSION, $this->fetchVersionLastUpgrade()->value);
		$this->assertEquals('replayed', $this->fetchVersionLastUpgrade()->note);
		$this->assertEquals(DOL_VERSION, $conf->global->MAIN_VERSION_LAST_UPGRADE);
	}

	/**
	 * testUpgradeDatabaseDoesNothingWhenTheClaimIsLost
	 *
	 * @return	void
	 */
	public function testUpgradeDatabaseDoesNothingWhenTheClaimIsLost()
	{
		global $db;

		dolibarr_set_const($db, 'MAIN_VERSION_LAST_UPGRADE', DOL_VERSION, 'chaine', 0, '', 0);
		$file = $this->writeMigrationFile('');

		$this->assertFalse(upgradeDatabaseToNewerReleaseOfSameMajorVersion($db, '24.0.1', $file));
		$this->assertEquals(DOL_VERSION, $this->fetchVersionLastUpgrade()->value);
		$this->assertEquals('', $this->fetchVersionLastUpgrade()->note);
	}

	/**
	 * testUpgradeDatabaseKeepsTheNewVersionWhenARequestFails
	 *
	 * @return	void
	 */
	public function testUpgradeDatabaseKeepsTheNewVersionWhenARequestFails()
	{
		global $db;

		dolibarr_set_const($db, 'MAIN_VERSION_LAST_UPGRADE', '24.0.1', 'chaine', 0, '', 0);
		$file = $this->writeMigrationFile("UPDATE llx_const SET;\n");

		$this->assertTrue(upgradeDatabaseToNewerReleaseOfSameMajorVersion($db, '24.0.1', $file));
		$this->assertEquals(DOL_VERSION, $this->fetchVersionLastUpgrade()->value);
		$this->assertEquals('replayed', $this->fetchVersionLastUpgrade()->note);
	}

	/**
	 * testUpgradeDatabaseKeepsTheOldVersionWhenTheFileIsMissing
	 *
	 * @return	void
	 */
	public function testUpgradeDatabaseKeepsTheOldVersionWhenTheFileIsMissing()
	{
		global $db;

		dolibarr_set_const($db, 'MAIN_VERSION_LAST_UPGRADE', '24.0.1', 'chaine', 0, '', 0);

		$this->assertFalse(upgradeDatabaseToNewerReleaseOfSameMajorVersion($db, '24.0.1', sys_get_temp_dir().'/nosuchmigrationfile.sql'));
		$this->assertEquals('24.0.1', $this->fetchVersionLastUpgrade()->value);
	}

	/**
	 * testEnableModule
	 *
	 * @return  void
	 */
	public function testEnableModule()
	{
		global $conf, $db, $langs, $user;

		require_once dirname(__FILE__).'/../../htdocs/core/modules/modExpenseReport.class.php';
		print "Enable module modExpenseReport";
		$moduledescriptor = new modExpenseReport($db);

		$result = $moduledescriptor->remove();

		$result = $moduledescriptor->init();
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(1, $result, "Enable module modExpenseReport");
		$conf->setValues($db);

		require_once dirname(__FILE__).'/../../htdocs/core/modules/modApi.class.php';
		print "Enable module modAPI";
		$moduledescriptor = new modApi($db);

		$result = $moduledescriptor->remove();

		$result = $moduledescriptor->init();
		print __METHOD__." result=".$result."\n";
		$this->assertEquals(1, $result, "Enable module modAPI");
		$conf->setValues($db);
	}
}
