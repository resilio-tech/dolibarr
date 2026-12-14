<?php
/* Copyright (C) 2026       Maximilien Valenzano    <slordef.vikamet@gmail.com>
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
 *      \file       test/phpunit/AccountancyCategoryTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountancycategory.class.php';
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
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class AccountancyCategoryTest extends CommonClassTest
{
	/**
	 * Insert a group into an entity.
	 *
	 * @param	int		$entity		Entity of the group
	 * @param	string	$code		Code of the group
	 * @return	int					Id of the group
	 */
	private function insertGroup(int $entity, string $code): int
	{
		global $db;

		$sql = "INSERT INTO ".$db->prefix()."c_accounting_category (entity, code, label, range_account, formula, position, fk_country, active)";
		$sql .= " VALUES (".$entity.", '".$db->escape($code)."', 'Research', '7', '', 10, 1, 1)";
		$this->assertNotFalse($db->query($sql));

		return (int) $db->last_insert_id($db->prefix()."c_accounting_category");
	}

	/**
	 * testSetupListShowsOnlyGroupsOfCurrentEntity
	 *
	 * @return	void
	 */
	public function testSetupListShowsOnlyGroupsOfCurrentEntity()
	{
		global $conf, $db;

		$ownGroupId = $this->insertGroup($conf->entity, 'LIST_GROUP');
		$otherGroupId = $this->insertGroup($conf->entity + 1, 'LIST_GROUP');

		$category = new AccountancyCategory($db);
		$resql = $db->query($category->getSetupListSql());
		$this->assertNotFalse($resql);
		$ids = array();
		while ($obj = $db->fetch_object($resql)) {
			$ids[] = (int) $obj->rowid;
		}

		$this->assertContains($ownGroupId, $ids);
		$this->assertNotContains($otherGroupId, $ids);
	}

	/**
	 * testUpdateSetupFieldsKeepsEntity
	 *
	 * @return	void
	 */
	public function testUpdateSetupFieldsKeepsEntity()
	{
		global $conf, $db;

		$otherEntity = $conf->entity + 1;
		$ownGroupId = $this->insertGroup($conf->entity, 'EDIT_GROUP');
		$otherGroupId = $this->insertGroup($otherEntity, 'EDIT_GROUP');

		$category = new AccountancyCategory($db);
		$this->assertSame(1, $category->updateSetupFields($ownGroupId, array('label' => 'Research income')));
		$this->assertSame(1, $category->updateSetupFields($otherGroupId, array('label' => 'Research income')));

		$resql = $db->query("SELECT rowid, entity, label FROM ".$db->prefix()."c_accounting_category WHERE rowid IN (".$ownGroupId.", ".$otherGroupId.")");
		$groups = array();
		while ($obj = $db->fetch_object($resql)) {
			$groups[(int) $obj->rowid] = $obj;
		}

		$this->assertSame($conf->entity, (int) $groups[$ownGroupId]->entity);
		$this->assertSame('Research income', $groups[$ownGroupId]->label);
		$this->assertSame($otherEntity, (int) $groups[$otherGroupId]->entity);
		$this->assertSame('Research', $groups[$otherGroupId]->label, 'A group of another entity is not modified');
	}
}
