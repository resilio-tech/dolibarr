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
 *      \file       test/phpunit/PaymentSocialContributionTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/compta/bank/class/account.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/sociales/class/chargesociales.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/sociales/class/paymentsocialcontribution.class.php';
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
class PaymentSocialContributionTest extends CommonClassTest
{
	/**
	 * Create a social contribution.
	 *
	 * @param	int		$type		Id of the type of contribution
	 * @param	float	$amount		Amount of the contribution
	 * @return	ChargeSociales		The social contribution
	 */
	private function createContribution(int $type, float $amount): ChargeSociales
	{
		global $db, $user;

		$charge = new ChargeSociales($db);
		$charge->initAsSpecimen();
		$charge->type = $type;
		$charge->amount = $amount;
		$this->assertGreaterThan(0, $charge->create($user), (string) $charge->error);

		return $charge;
	}

	/**
	 * One payment settles several social contributions with a single bank line, and deleting it removes everything.
	 *
	 * @return void
	 */
	public function testPaySeveralContributionsWithOnePayment(): void
	{
		global $db, $user;

		$account = new Account($db);
		$account->initAsSpecimen();
		$account->ref = 'SCMULTI';
		$account->date_solde = dol_now();
		$this->assertGreaterThan(0, $account->create($user), (string) $account->error);

		$charge1 = $this->createContribution(1, 100);
		$charge2 = $this->createContribution(2, 250);

		$payment = new PaymentSocialContribution($db);
		$payment->chid = $charge1->id;
		$payment->datepaye = dol_now();
		$payment->amounts = array($charge1->id => 100, $charge2->id => 150);
		$payment->paiementtype = dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
		$this->assertGreaterThan(0, $payment->create($user, 1), (string) $payment->error);
		$this->assertGreaterThan(0, $payment->addPaymentToBank($user, 'payment_sc', '(SocialContributionPayment)', $account->id, '', ''), (string) $payment->error);

		$resql = $db->query("SELECT DISTINCT fk_bank FROM ".MAIN_DB_PREFIX."paiementcharge WHERE fk_charge IN (".((int) $charge1->id).", ".((int) $charge2->id).")");
		$this->assertSame(1, $db->num_rows($resql));
		$fkbank = (int) $db->fetch_object($resql)->fk_bank;
		$this->assertGreaterThan(0, $fkbank);

		$bankline = new AccountLine($db);
		$bankline->fetch($fkbank);
		$this->assertEquals(-250, $bankline->amount);
		$this->assertSame(1, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE fk_account = ".((int) $account->id)." AND label = '(SocialContributionPayment)'")));

		$resql = $db->query("SELECT type, COUNT(*) as nb FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".$fkbank." AND type <> 'user' GROUP BY type ORDER BY type");
		$links = array();
		while ($obj = $db->fetch_object($resql)) {
			$links[$obj->type] = (int) $obj->nb;
		}
		$this->assertSame(array('payment_sc' => 2, 'sc' => 2), $links);

		$charge1->fetch($charge1->id);
		$charge2->fetch($charge2->id);
		$this->assertEquals(1, $charge1->paye);
		$this->assertEquals(0, $charge2->paye);
		$this->assertEquals(100, $charge1->getSommePaiement());
		$this->assertEquals(150, $charge2->getSommePaiement());

		$tocheck = new PaymentSocialContribution($db);
		$tocheck->fetch($payment->paymentids[$charge2->id]);
		$this->assertEquals(150, $tocheck->amount);
		$this->assertSame($fkbank, (int) $tocheck->bank_line);
		$this->assertSame(-1, $tocheck->delete($user));
		$this->assertSame(2, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."paiementcharge WHERE fk_bank = ".$fkbank)));

		$charge1->setUnpaid($user);
		$this->assertGreaterThan(0, $tocheck->delete($user), (string) $tocheck->error);

		$this->assertSame(0, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."paiementcharge WHERE fk_charge IN (".((int) $charge1->id).", ".((int) $charge2->id).")")));
		$this->assertSame(0, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE rowid = ".$fkbank)));
		$this->assertSame(0, $db->num_rows($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".$fkbank)));
		$this->assertEquals(0, $charge2->getSommePaiement());
	}
}
