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
 *      \file       test/phpunit/PaymentVATTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/compta/bank/class/account.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/tva/class/tva.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/tva/class/paymentvat.class.php';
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
class PaymentVATTest extends CommonClassTest
{
	/**
	 * Create a VAT return.
	 *
	 * @param	float	$amount		Amount of the return
	 * @return	Tva					The VAT return
	 */
	private function createVatReturn(float $amount): Tva
	{
		global $db, $user;

		$tva = new Tva($db);
		$tva->initAsSpecimen();
		$tva->label = 'VAT return '.$amount;
		$tva->amount = $amount;
		$this->assertGreaterThan(0, $tva->create($user), (string) $tva->error);

		return $tva;
	}

	/**
	 * One payment settles several VAT returns with a single bank line, and deleting it removes everything.
	 *
	 * @return void
	 */
	public function testPaySeveralVatReturnsWithOnePayment(): void
	{
		global $db, $user;

		$account = new Account($db);
		$account->initAsSpecimen();
		$account->ref = 'VATMULTI';
		$account->date_solde = dol_now();
		$this->assertGreaterThan(0, $account->create($user), (string) $account->error);

		$tva1 = $this->createVatReturn(100);
		$tva2 = $this->createVatReturn(250);

		$payment = new PaymentVAT($db);
		$payment->chid = $tva1->id;
		$payment->datepaye = dol_now();
		$payment->amounts = array($tva1->id => 100, $tva2->id => 150);
		$payment->paiementtype = dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
		$this->assertGreaterThan(0, $payment->create($user, 1), (string) $payment->error);
		$this->assertGreaterThan(0, $payment->addPaymentToBank($user, 'payment_vat', '(VATPayment)', $account->id, '', ''), (string) $payment->error);

		$resql = $db->query("SELECT DISTINCT fk_bank FROM ".MAIN_DB_PREFIX."payment_vat WHERE fk_tva IN (".((int) $tva1->id).", ".((int) $tva2->id).")");
		$this->assertSame(1, $db->num_rows($resql));
		$fkbank = (int) $db->fetch_object($resql)->fk_bank;
		$this->assertGreaterThan(0, $fkbank);

		$bankline = new AccountLine($db);
		$bankline->fetch($fkbank);
		$this->assertEquals(-250, $bankline->amount);
		$this->assertSame(1, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE fk_account = ".((int) $account->id)." AND label = '(VATPayment)'")));

		$resql = $db->query("SELECT type, COUNT(*) as nb FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".$fkbank." GROUP BY type ORDER BY type");
		$links = array();
		while ($obj = $db->fetch_object($resql)) {
			$links[$obj->type] = (int) $obj->nb;
		}
		$this->assertSame(array('payment_vat' => 2, 'vat' => 2), $links);

		$tva1->fetch($tva1->id);
		$tva2->fetch($tva2->id);
		$this->assertEquals(1, $tva1->paye);
		$this->assertEquals(0, $tva2->paye);
		$this->assertEquals(100, $tva1->getSommePaiement());
		$this->assertEquals(150, $tva2->getSommePaiement());

		$tocheck = new PaymentVAT($db);
		$tocheck->fetch($payment->paymentids[$tva2->id]);
		$this->assertEquals(150, $tocheck->amount);
		$this->assertSame($fkbank, (int) $tocheck->bank_line);
		$this->assertSame(-1, $tocheck->delete($user));
		$this->assertSame(2, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."payment_vat WHERE fk_bank = ".$fkbank)));

		$tva1->setUnpaid($user);
		$this->assertGreaterThan(0, $tocheck->delete($user), (string) $tocheck->error);

		$this->assertSame(0, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."payment_vat WHERE fk_tva IN (".((int) $tva1->id).", ".((int) $tva2->id).")")));
		$this->assertSame(0, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE rowid = ".$fkbank)));
		$this->assertSame(0, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".$fkbank)));
		$this->assertEquals(0, $tva2->getSommePaiement());
	}

	/**
	 * Only a user with the right to delete taxes can delete a VAT payment.
	 *
	 * @return void
	 */
	public function testDeleteRightOnVatPayment(): void
	{
		global $db, $user;

		$this->assertEquals(1, restrictedArea($user, 'payment_vat', 0, '', '', 'fk_soc', 'rowid', 0, 1, 'delete'));

		$taxuser = new User($db);
		$taxuser->id = 999999;
		$taxuser->rights = new stdClass();
		$taxuser->rights->tax = new stdClass();
		$taxuser->rights->tax->charges = new stdClass();
		$taxuser->rights->tax->charges->lire = 1;
		$taxuser->rights->tax->charges->creer = 1;
		$this->assertEquals(1, restrictedArea($taxuser, 'payment_vat', 0, '', '', 'fk_soc', 'rowid', 0, 1, 'read'));
		$this->assertEquals(0, restrictedArea($taxuser, 'payment_vat', 0, '', '', 'fk_soc', 'rowid', 0, 1, 'delete'));
	}
}
