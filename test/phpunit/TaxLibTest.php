<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * @file test/phpunit/TaxLibTest.php
 * @ingroup test
 * @brief Integration tests for invoice tax reports.
 */

global $db, $conf;
if (!defined('DOL_DOCUMENT_ROOT')) {
	require_once __DIR__.'/../../htdocs/master.inc.php';
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/tax.lib.php';

/**
 * @backupGlobals disabled
 */
class TaxLibTest extends PHPUnit\Framework\TestCase
{
	/**
	 * Compare both report groupings, tax modes and situation representations.
	 *
	 * @return void
	 */
	public function testSituationInvoiceAmounts(): void
	{
		global $db, $conf;
		if (isModEnabled('multicompany')) {
			$this->markTestSkipped('This fixture uses an isolated entity without Multicompany sharing.');
		}
		$savedconf = $conf;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		$conf->entity = 90040373;
		try {
			foreach (array(0, 1) as $productType) {
				foreach (array(0, 1, 2) as $situationMode) {
					foreach (array('invoice', 'payment') as $taxMode) {
						$conf->global->INVOICE_USE_SITUATION = $situationMode;
						$conf->global->TAX_MODE_SELL_PRODUCT = $taxMode;
						$conf->global->TAX_MODE_SELL_SERVICE = $taxMode;
						$conf->global->MAIN_MAX_DECIMALS_TOT = 2;
						$db->begin();
						try {
							$this->createSituationFixture($productType, $situationMode);
							foreach (array('vat', 'localtax1', 'localtax2') as $tax) {
								// The stock service/invoice path in modes 0/2 has no datep column.
								// Assert those existing warnings rather than fix another mode here.
								$warnings = array();
								set_error_handler(function ($severity, $message) use (&$warnings) {
									if (($severity == E_WARNING && $message === 'Undefined array key "datep"')
										|| ($severity == E_NOTICE && $message === 'Undefined index: datep')) {
										$warnings[] = $message;
										return true;
									}
									return false;
								});
								try {
									$reports = array(
										tax_by_rate($tax, $db, 0, 0, 0, 0, 0, 'sell'),
										tax_by_thirdparty($tax, $db, 0, 0, 0, 0, 'sell'),
									);
								} finally {
									restore_error_handler();
								}
								$this->assertCount($situationMode != 1 && $productType == 1 && $taxMode == 'invoice' ? 6 : 0, $warnings);
								foreach ($reports as $report) {
									$this->assertIsArray($report);
									$this->assertCount(1, $report);
									$amounts = reset($report);
									$this->assertEquals(100000, $amounts['totalht']);
									$this->assertEquals(20000, $amounts['vat']);
									$this->assertEquals(1000, $amounts['localtax1']);
									$this->assertEquals(2000, $amounts['localtax2']);
									$collected = 0;
									foreach ($amounts['vat_list'] as $key => $vat) {
										$collected += $taxMode == 'invoice' ? $vat : $vat * $amounts['payment_amount'][$key] / $amounts['ftotal_ttc'][$key];
									}
									$this->assertEquals($taxMode == 'invoice' ? 20000 : 10000, $collected);
								}
							}
						} finally {
							$db->rollback();
						}
					}
				}
			}
		} finally {
			$conf = $savedconf;
		}
	}

	/**
	 * Credit notes affect previous progress; another entity must not affect the report.
	 *
	 * @return void
	 */
	public function testCreditNotesAndEntityIsolation(): void
	{
		global $db, $conf;
		if (isModEnabled('multicompany')) {
			$this->markTestSkipped('This fixture uses an isolated entity without Multicompany sharing.');
		}
		$savedconf = $conf;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		$conf->entity = 90040373;
		$conf->global->INVOICE_USE_SITUATION = 1;
		$conf->global->TAX_MODE_SELL_PRODUCT = 'invoice';
		$conf->global->TAX_MODE_SELL_SERVICE = 'invoice';
		$conf->global->MAIN_MAX_DECIMALS_TOT = 2;
		$db->begin();
		try {
			$this->createSituationFixture(0, 1);
			$result = $db->query('SELECT f.rowid, f.fk_soc, fd.rowid as lineid FROM '.MAIN_DB_PREFIX.'facture as f INNER JOIN '.MAIN_DB_PREFIX.'facturedet as fd ON fd.fk_facture = f.rowid WHERE f.entity = '.((int) $conf->entity).' AND f.situation_counter = 1');
			$this->assertNotFalse($result);
			$first = $db->fetch_object($result);
			$this->assertIsObject($first);
			foreach (array($conf->entity, $conf->entity + 1) as $entity) {
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facture (ref, entity, type, fk_soc, fk_statut, datef, total_ht, total_tva, total_ttc, situation_cycle_ref)';
				$sql .= " VALUES ('TEST40373-CREDIT', ".((int) $entity).', 2, '.((int) $first->fk_soc).", 1, '2100-01-01', -10000, -2000, -12300, ".((int) $first->fk_soc).')';
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
				$creditid = $db->last_insert_id(MAIN_DB_PREFIX.'facture');
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facturedet (fk_facture, product_type, tva_tx, total_ht, total_tva, total_ttc, total_localtax1, total_localtax2, situation_percent, fk_prev_id)';
				$sql .= ' VALUES ('.((int) $creditid).', 0, 20, -10000, -2000, -12300, -100, -200, -10, '.((int) $first->lineid).')';
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
				foreach (array(tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'sell'), tax_by_thirdparty('vat', $db, 0, 0, 0, 0, 'sell')) as $report) {
					$this->assertIsArray($report);
					$this->assertCount(1, $report);
					$amounts = reset($report);
					$this->assertEquals(100000, $amounts['totalht']);
					$this->assertEquals(20000, $amounts['vat']);
				}
			}
			// A zero-progress line must not cause a division by zero.
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facturedet (fk_facture, product_type, tva_tx, total_ht, total_tva, total_ttc, situation_percent)';
			$sql .= ' VALUES ('.((int) $first->rowid).', 0, 20, 0, 0, 0, 0)';
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			$report = tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'sell');
			$this->assertIsArray($report);
			$this->assertEquals(20000, reset($report)['vat']);
			// Ordinary invoices use their stored incremental amounts even in legacy mode.
			$this->assertNotFalse($db->query('UPDATE '.MAIN_DB_PREFIX.'facture SET type = 0 WHERE entity = '.((int) $conf->entity)));
			$report = tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'sell');
			$this->assertIsArray($report);
			$this->assertEquals(38000, reset($report)['vat']);
		} finally {
			$db->rollback();
			$conf = $savedconf;
		}
	}

	/**
	 * Supplier invoices with reverse charge get one block per reverse charge rate, with the VAT booked in accounting.
	 *
	 * @return void
	 */
	public function testReverseChargeSupplierInvoicesByRate(): void
	{
		global $db, $conf, $mysoc;
		if (isModEnabled('multicompany')) {
			$this->markTestSkipped('This fixture uses an isolated entity without Multicompany sharing.');
		}
		$savedconf = $conf;
		$savedcountrycode = $mysoc->country_code;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		$conf->entity = 90040373;
		$conf->global->TAX_MODE_BUY_PRODUCT = 'invoice';
		$conf->global->MAIN_MAX_DECIMALS_TOT = 2;
		$mysoc->country_code = 'FR';
		$db->begin();
		try {
			$socid = $this->createReverseChargeFixture();
			$this->assertNotFalse($db->query('INSERT INTO '.MAIN_DB_PREFIX."product (ref, entity, label, fk_product_type, tva_tx) VALUES ('TEST160-PRODUCT', ".((int) $conf->entity).", 'Product at 10%', 0, 10)"), (string) $db->lasterror());
			$productid = $db->last_insert_id(MAIN_DB_PREFIX.'product');
			$this->createSupplierInvoiceLinesFixture($socid, 1, 'RC', array(array('NULL', 18356.38, 0), array($productid, 1000, 0)));
			$this->createSupplierInvoiceLinesFixture($socid, 1, 'RC-CREDIT', array(array($productid, -100, 0)), 2);
			$this->createSupplierInvoiceLinesFixture($socid, 1, 'RC-WITH-VAT', array(array('NULL', 100, 20), array('NULL', 50, 0)));
			$this->createSupplierInvoiceLinesFixture($socid, 0, 'NORMAL', array(array('NULL', 500, 0)));

			$report = tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'buy');
			$this->assertIsArray($report);
			$this->assertEqualsCanonicalizing(array('RC 20', 'RC 10', '0.000', '20.000'), array_keys($report));
			$this->assertSame('20', $report['RC 20']['reverse_charge_rate']);
			$this->assertEquals(18356.38, $report['RC 20']['totalht']);
			$this->assertEquals(3671.28, $report['RC 20']['vat']);
			$this->assertEquals(array(3671.28), $report['RC 20']['vat_list']);
			$this->assertSame('10', $report['RC 10']['reverse_charge_rate']);
			$this->assertEquals(900, $report['RC 10']['totalht']);
			$this->assertEquals(90, $report['RC 10']['vat']);
			$this->assertArrayNotHasKey('reverse_charge_rate', $report['0.000']);
			$this->assertEquals(550, $report['0.000']['totalht']);
			$this->assertEquals(0, $report['0.000']['vat']);
			$this->assertEquals(100, $report['20.000']['totalht']);
			$this->assertEquals(20, $report['20.000']['vat']);

			$conf->global->MAIN_NOT_INCLUDE_ZERO_VAT_IN_REPORTS = 1;
			$report = tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'buy');
			$this->assertIsArray($report);
			$this->assertEqualsCanonicalizing(array('RC 20', 'RC 10', '20.000'), array_keys($report));
			$this->assertEquals(3671.28, $report['RC 20']['vat']);
			$this->assertEquals(90, $report['RC 10']['vat']);
			unset($conf->global->MAIN_NOT_INCLUDE_ZERO_VAT_IN_REPORTS);

			$mysoc->country_code = 'CH';
			$report = tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'buy');
			$this->assertIsArray($report);
			$this->assertEqualsCanonicalizing(array('0.000', '20.000'), array_keys($report));
			$this->assertEquals(19806.38, $report['0.000']['totalht']);
			$this->assertEquals(0, $report['0.000']['vat']);

			$conf->global->MAIN_NOT_INCLUDE_ZERO_VAT_IN_REPORTS = 1;
			$report = tax_by_rate('vat', $db, 0, 0, 0, 0, 0, 'buy');
			$this->assertIsArray($report);
			$this->assertSame(array('20.000'), array_keys($report));
		} finally {
			$db->rollback();
			$conf = $savedconf;
			$mysoc->country_code = $savedcountrycode;
		}
	}

	/**
	 * With purchases on payment date, each payment of a reverse charge invoice carries its share of the reverse charge VAT.
	 *
	 * @return void
	 */
	public function testReverseChargeSupplierInvoicePaidOverTwoMonths(): void
	{
		global $db, $conf, $mysoc;
		if (isModEnabled('multicompany')) {
			$this->markTestSkipped('This fixture uses an isolated entity without Multicompany sharing.');
		}
		$savedconf = $conf;
		$savedcountrycode = $mysoc->country_code;
		$conf = clone $conf;
		$conf->global = clone $conf->global;
		$conf->entity = 90040373;
		$conf->global->TAX_MODE_BUY_PRODUCT = 'payment';
		$conf->global->MAIN_MAX_DECIMALS_TOT = 2;
		$mysoc->country_code = 'FR';
		$db->begin();
		try {
			$socid = $this->createReverseChargeFixture();
			$invoiceid = $this->createSupplierInvoiceLinesFixture($socid, 1, 'RC', array(array('NULL', 18356.38, 0)));
			foreach (array(11, 12) as $month) {
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'paiementfourn (ref, entity, datep, amount, fk_paiement, fk_bank)';
				$sql .= " VALUES ('TEST160-".$month."', ".((int) $conf->entity).", '2100-".$month."-15', 9178.19, 2, 0)";
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
				$paymentid = $db->last_insert_id(MAIN_DB_PREFIX.'paiementfourn');
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'paiementfourn_facturefourn (fk_paiementfourn, fk_facturefourn, amount)';
				$sql .= ' VALUES ('.((int) $paymentid).', '.((int) $invoiceid).', 9178.19)';
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			}

			foreach (array(11, 12) as $month) {
				$report = tax_by_rate('vat', $db, 2100, 0, 0, 0, 0, 'buy', $month);
				$this->assertIsArray($report);
				$this->assertSame(array('RC 20'), array_keys($report));
				$this->assertEquals(array(3671.28), $report['RC 20']['vat_list']);
				$this->assertEquals(1835.64, price2num($report['RC 20']['vat_list'][0] * $report['RC 20']['payment_amount'][0] / $report['RC 20']['ftotal_ttc'][0], 'MT'));
			}
		} finally {
			$db->rollback();
			$conf = $savedconf;
			$mysoc->country_code = $savedcountrycode;
		}
	}

	/**
	 * Create a supplier and a 20% default VAT rate for France in the isolated entity.
	 *
	 * @return int Supplier id
	 */
	private function createReverseChargeFixture(): int
	{
		global $db, $conf;
		$this->assertNotFalse($db->query('INSERT INTO '.MAIN_DB_PREFIX."c_tva (fk_pays, taux, entity, active) SELECT rowid, 20, ".((int) $conf->entity).", 1 FROM ".MAIN_DB_PREFIX."c_country WHERE code = 'FR'"), (string) $db->lasterror());
		$this->assertNotFalse($db->query('INSERT INTO '.MAIN_DB_PREFIX."societe (nom, entity) VALUES ('Reverse charge supplier', ".((int) $conf->entity).')'), (string) $db->lasterror());
		return (int) $db->last_insert_id(MAIN_DB_PREFIX.'societe');
	}

	/**
	 * Create a validated supplier invoice dated 2100-01-01 with product lines given as (product id or 'NULL', amount excl. VAT, VAT rate).
	 *
	 * @param int $socid Supplier id
	 * @param int $reversecharge 1 when the invoice is marked as reverse charge
	 * @param string $ref Suffix of the invoice ref
	 * @param array<array{0:int|string,1:float,2:float}> $lines Lines of the invoice
	 * @param int $type Invoice type
	 * @return int Invoice id
	 */
	private function createSupplierInvoiceLinesFixture(int $socid, int $reversecharge, string $ref, array $lines, int $type = 0): int
	{
		global $db, $conf;
		$totalht = 0;
		$totalvat = 0;
		foreach ($lines as $line) {
			$totalht += $line[1];
			$totalvat += $line[1] * $line[2] / 100;
		}
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facture_fourn (ref, entity, type, fk_soc, fk_statut, datef, vat_reverse_charge, total_ht, total_tva, total_ttc)';
		$sql .= " VALUES ('TEST160-".$db->escape($ref)."', ".((int) $conf->entity).', '.$type.', '.$socid.", 1, '2100-01-01', ".$reversecharge.', '.$totalht.', '.$totalvat.', '.($totalht + $totalvat).')';
		$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
		$invoiceid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'facture_fourn');
		foreach ($lines as $line) {
			$vat = $line[1] * $line[2] / 100;
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facture_fourn_det (fk_facture_fourn, fk_product, product_type, tva_tx, total_ht, tva, total_ttc)';
			$sql .= ' VALUES ('.$invoiceid.', '.$line[0].', 0, '.$line[2].', '.$line[1].', '.$vat.', '.($line[1] + $vat).')';
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
		}
		return $invoiceid;
	}

	/**
	 * Create cumulative or incremental lines, with two partial payments per invoice.
	 *
	 * @param int $productType Product or service
	 * @param int $situationMode Situation representation
	 * @return void
	 */
	private function createSituationFixture($productType, $situationMode): void
	{
		global $db, $conf;
		$this->assertNotFalse($db->query('INSERT INTO '.MAIN_DB_PREFIX."societe (nom, entity) VALUES ('Tax report fixture', ".((int) $conf->entity).')'), (string) $db->lasterror());
		$socid = $db->last_insert_id(MAIN_DB_PREFIX.'societe');
		$previousLine = 0;
		foreach (array(30, 70, 100) as $rank => $progress) {
			$delta = $rank == 1 ? 40 : 30;
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facture (ref, entity, type, fk_soc, fk_statut, datef, total_ht, total_tva, total_ttc, situation_cycle_ref, situation_counter)';
			$sql .= " VALUES ('TEST40373-".$rank."', ".((int) $conf->entity).', 5, '.((int) $socid).", 1, '2100-01-01', ".($delta * 1000).', '.($delta * 200).', '.($delta * 1230).', '.((int) $socid).', '.($rank + 1).')';
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			$invoiceid = $db->last_insert_id(MAIN_DB_PREFIX.'facture');
			$lineProgress = $situationMode == 1 ? $progress : $delta;
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'facturedet (fk_facture, product_type, tva_tx, localtax1_tx, localtax2_tx, total_ht, total_tva, total_ttc, total_localtax1, total_localtax2, situation_percent, fk_prev_id)';
			$sql .= ' VALUES ('.((int) $invoiceid).', '.((int) $productType).', 20, 1, 2, '.($lineProgress * 1000).', '.($lineProgress * 200).', '.($lineProgress * 1230).', '.($lineProgress * 10).', '.($lineProgress * 20).', '.$lineProgress.', '.($previousLine > 0 ? (int) $previousLine : 'NULL').')';
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			$previousLine = $db->last_insert_id(MAIN_DB_PREFIX.'facturedet');
			foreach (array(1, 2) as $part) {
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'paiement (entity, ref, datep, amount, fk_paiement)';
				$sql .= ' VALUES ('.((int) $conf->entity).", 'TEST40373-".$rank.'-'.$part."', '2100-01-02', ".($delta * 1230 / 4).', 1)';
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
				$paymentid = $db->last_insert_id(MAIN_DB_PREFIX.'paiement');
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'paiement_facture (fk_paiement, fk_facture, amount)';
				$sql .= ' VALUES ('.((int) $paymentid).', '.((int) $invoiceid).', '.($delta * 1230 / 4).')';
				$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			}
		}
	}
}
