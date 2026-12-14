<?php
/* Copyright (C) 2026		Maximilien Valenzano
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
 */

/**
 * \file		htdocs/accountancy/closure/invoicestoissue.php
 * \ingroup		Accountancy
 * \brief		Open customer orders left to invoice at the end of a year
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("accountancy", "bills", "orders", "sendings"));

$action = GETPOST('action', 'aZ09');
$journalcode = GETPOST('code_journal', 'alpha');
$year = GETPOSTINT('year');
if ($year < 1000 || $year > 9999) {
	$year = (int) dol_print_date(dol_now(), '%Y');
}

if (!isModEnabled('accounting') || !isModEnabled('order')) {
	accessforbidden();
}
if ($user->socid > 0) {
	accessforbidden();
}
if (!$user->hasRight('accounting', 'mouvements', 'lire') || !$user->hasRight('commande', 'lire')) {
	accessforbidden();
}

$permissiontoadd = $user->hasRight('accounting', 'mouvements', 'creer');

$hookmanager->initHooks(array('accountancyinvoicestoissue'));

$endofyear = $year.'-12-31';

$sql = "SELECT c.rowid, c.ref, c.date_commande, c.date_livraison, c.total_ht, s.rowid as socid, s.nom as name,";
$sql .= " (SELECT SUM(f.total_ht) FROM ".$db->prefix()."element_element as ee, ".$db->prefix()."facture as f";
$sql .= " WHERE ((ee.sourcetype = 'commande' AND ee.fk_source = c.rowid AND ee.targettype = 'facture' AND ee.fk_target = f.rowid)";
$sql .= " OR (ee.sourcetype = 'facture' AND ee.fk_source = f.rowid AND ee.targettype = 'commande' AND ee.fk_target = c.rowid))";
$sql .= " AND f.fk_statut IN (".Facture::STATUS_VALIDATED.", ".Facture::STATUS_CLOSED.") AND f.datef <= '".$db->escape($endofyear)."') as invoiced";
$sql .= " FROM ".$db->prefix()."commande as c";
$sql .= " JOIN ".$db->prefix()."societe as s ON s.rowid = c.fk_soc";
$sql .= " WHERE c.entity IN (".getEntity('commande').")";
$sql .= " AND c.fk_statut IN (".Commande::STATUS_VALIDATED.", ".Commande::STATUS_SHIPMENTONPROCESS.", ".Commande::STATUS_CLOSED.")";
$sql .= " AND c.facture = 0";
$sql .= " AND c.date_commande <= '".$db->escape($endofyear)."'";
$sql .= " ORDER BY c.date_commande, c.ref";

$orders = array();
$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}
while ($obj = $db->fetch_object($resql)) {
	$orders[] = $obj;
}
$db->free($resql);

$productaccountalias = (getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED') ? 'ppe' : 'p');
$rows = array();
foreach ($orders as $order) {
	$invoiced = (float) $order->invoiced;
	if ((float) $order->total_ht - $invoiced <= 0) {
		continue;
	}

	$doneperaccount = array();
	$sqllines = "SELECT cd.total_ht, cd.date_start, cd.date_end, cd.product_type, ".$productaccountalias.".accountancy_code_sell";
	$sqllines .= " FROM ".$db->prefix()."commandedet as cd";
	$sqllines .= " LEFT JOIN ".$db->prefix()."product as p ON p.rowid = cd.fk_product";
	if (getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED')) {
		$sqllines .= " LEFT JOIN ".$db->prefix()."product_perentity as ppe ON ppe.fk_product = p.rowid AND ppe.entity = ".((int) $conf->entity);
	}
	$sqllines .= " WHERE cd.fk_commande = ".((int) $order->rowid)." AND cd.special_code <> 3";
	$resqllines = $db->query($sqllines);
	if (!$resqllines) {
		dol_print_error($db);
		exit;
	}
	while ($line = $db->fetch_object($resqllines)) {
		$datestart = $line->date_start ?: $order->date_commande;
		$dateend = $line->date_end ?: ($order->date_livraison ?: $datestart);
		$account = (string) $line->accountancy_code_sell;
		if ($account === '' || $account == '-1') {
			$account = getDolGlobalString($line->product_type == Product::TYPE_SERVICE ? 'ACCOUNTING_SERVICE_SOLD_ACCOUNT' : 'ACCOUNTING_PRODUCT_SOLD_ACCOUNT', 'NotDefined');
		}
		$doneperaccount[$account] = ($doneperaccount[$account] ?? 0.0) + accountingAmountDoneByEndOfYear((float) $line->total_ht, $datestart, $dateend, $year);
	}
	$db->free($resqllines);

	$lefttoinvoice = accountingOrderAmountsLeftToInvoice((float) $order->total_ht, array_sum($doneperaccount), $invoiced);
	$credits = ($lefttoinvoice['year'] > 0 ? accountingProrateAmountOnAccounts($lefttoinvoice['year'], $doneperaccount) : array());
	$rows[] = array('order' => $order, 'invoiced' => $invoiced, 'lefttoinvoice' => $lefttoinvoice, 'credits' => $credits);
}


/*
 * Actions
 */

if ($action == 'createentry' && $permissiontoadd) {
	$accountinvoicestoissue = getDolGlobalString('ACCOUNTING_ACCOUNT_INVOICES_TO_ISSUE');
	$journal = new AccountingJournal($db);
	$error = 0;
	if ($accountinvoicestoissue === '' || $accountinvoicestoissue == '-1') {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ACCOUNTING_ACCOUNT_INVOICES_TO_ISSUE')), null, 'errors');
		$error++;
	}
	if ($journal->fetch(0, $journalcode) <= 0) {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Journal')), null, 'errors');
		$error++;
	}

	if (!$error) {
		$bookkeeping = new BookKeeping($db);
		$piecenum = (int) $bookkeeping->getNextNumMvt('_tmp');
		$ref = $bookkeeping->getNextNumRef();
		$accountlabels = array();
		$accountingaccount = new AccountingAccount($db);

		$db->begin();
		foreach ($rows as $row) {
			$lines = array(array('account' => $accountinvoicestoissue, 'debit' => $row['lefttoinvoice']['year'], 'credit' => 0.0));
			foreach ($row['credits'] as $account => $amount) {
				$lines[] = array('account' => (string) $account, 'debit' => 0.0, 'credit' => $amount);
			}
			foreach ($lines as $line) {
				if ($line['debit'] == 0 && $line['credit'] == 0) {
					continue;
				}
				if (!isset($accountlabels[$line['account']])) {
					$accountlabels[$line['account']] = ($accountingaccount->fetch(0, $line['account'], true) > 0 ? $accountingaccount->label : '');
				}
				$bookkeeping = new BookKeeping($db);
				$bookkeeping->doc_date = dol_mktime(0, 0, 0, 12, 31, $year);
				$bookkeeping->doc_type = '';
				$bookkeeping->doc_ref = $langs->transnoentitiesnoconv('InvoicesToIssue').' '.$year;
				$bookkeeping->ref = $ref;
				$bookkeeping->piece_num = $piecenum;
				$bookkeeping->code_journal = $journal->code;
				$bookkeeping->journal_label = $journal->label;
				$bookkeeping->fk_doc = 0;
				$bookkeeping->fk_docdet = 0;
				$bookkeeping->numero_compte = $line['account'];
				$bookkeeping->label_compte = $accountlabels[$line['account']];
				$bookkeeping->label_operation = $row['order']->ref.' - '.$row['order']->name;
				$bookkeeping->debit = $line['debit'];
				$bookkeeping->credit = $line['credit'];
				$bookkeeping->montant = $line['debit'] + $line['credit'];
				$bookkeeping->amount = $bookkeeping->montant;
				$bookkeeping->sens = ($line['debit'] != 0 ? 'D' : 'C');
				if ($bookkeeping->createStd($user, 0, '_tmp') < 0) {
					setEventMessages($bookkeeping->error, $bookkeeping->errors, 'errors');
					$error++;
					break 2;
				}
			}
		}

		if (!$error) {
			$db->commit();
			header('Location: '.DOL_URL_ROOT.'/accountancy/bookkeeping/card.php?piece_num='.$piecenum.'&mode=_tmp');
			exit;
		}
		$db->rollback();
	}
}


/*
 * View
 */

$formaccounting = new FormAccounting($db);
$formother = new FormOther($db);
$orderstatic = new Commande($db);
$companystatic = new Societe($db);

llxHeader('', $langs->trans("InvoicesToIssue"), '', '', 0, 0, '', '', '', 'mod-accountancy page-closure-invoicestoissue');

print load_fiche_titre($langs->trans("InvoicesToIssue"), '', 'title_accountancy');

print '<span class="opacitymedium">'.$langs->trans("InvoicesToIssueDesc", dol_print_date(dol_mktime(0, 0, 0, 12, 31, $year), 'day')).'</span><br><br>';

print '<form method="GET" action="'.$_SERVER["PHP_SELF"].'">';
print $langs->trans("Year").' '.$formother->selectyear($year, 'year', 0, 5, 1);
print ' <input type="submit" class="button small" value="'.$langs->trans("Refresh").'">';
print '</form><br>';

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Order").'</td>';
print '<td>'.$langs->trans("Customer").'</td>';
print '<td class="center">'.$langs->trans("OrderDate").'</td>';
print '<td class="center">'.$langs->trans("DeliveryDate").'</td>';
print '<td class="right">'.$langs->trans("AmountHT").'</td>';
print '<td class="right">'.$langs->trans("AmountInvoiced").'</td>';
print '<td class="right">'.$langs->trans("LeftToInvoiceInYear", $year).'</td>';
print '<td class="right">'.$langs->trans("LeftToInvoiceInYear", $year + 1).'</td>';
print '</tr>';

$totals = array('total' => 0.0, 'invoiced' => 0.0, 'year' => 0.0, 'next' => 0.0);
foreach ($rows as $row) {
	$order = $row['order'];
	$orderstatic->id = (int) $order->rowid;
	$orderstatic->ref = $order->ref;
	$companystatic->id = (int) $order->socid;
	$companystatic->name = $order->name;

	print '<tr class="oddeven">';
	print '<td class="nowraponall">'.$orderstatic->getNomUrl(1).'</td>';
	print '<td class="tdoverflowmax200">'.$companystatic->getNomUrl(1, 'customer').'</td>';
	print '<td class="center">'.dol_print_date($db->jdate($order->date_commande), 'day').'</td>';
	print '<td class="center">'.dol_print_date($db->jdate($order->date_livraison), 'day').'</td>';
	print '<td class="right nowraponall amount">'.price($order->total_ht).'</td>';
	print '<td class="right nowraponall amount">'.price($row['invoiced']).'</td>';
	print '<td class="right nowraponall amount">'.price($row['lefttoinvoice']['year']).'</td>';
	print '<td class="right nowraponall amount">'.price($row['lefttoinvoice']['next']).'</td>';
	print '</tr>';

	$totals['total'] += (float) $order->total_ht;
	$totals['invoiced'] += $row['invoiced'];
	$totals['year'] += $row['lefttoinvoice']['year'];
	$totals['next'] += $row['lefttoinvoice']['next'];
}

if (empty($rows)) {
	print '<tr class="oddeven"><td colspan="8"><span class="opacitymedium">'.$langs->trans("NoRecordFound").'</span></td></tr>';
} else {
	print '<tr class="liste_total">';
	print '<td colspan="4">'.$langs->trans("Total").'</td>';
	print '<td class="right nowraponall amount">'.price($totals['total']).'</td>';
	print '<td class="right nowraponall amount">'.price($totals['invoiced']).'</td>';
	print '<td class="right nowraponall amount">'.price($totals['year']).'</td>';
	print '<td class="right nowraponall amount">'.price($totals['next']).'</td>';
	print '</tr>';
}

print '</table>';
print '</div>';

if ($permissiontoadd && $totals['year'] > 0) {
	print '<br><form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="createentry">';
	print '<input type="hidden" name="year" value="'.$year.'">';
	print $langs->trans("Journal").' '.$formaccounting->select_journal($journalcode, 'code_journal', 1, 0, 1, 1);
	print ' <input type="submit" class="button" value="'.$langs->trans("CreateInvoicesToIssueEntry", $year).'">';
	print '</form>';
}

llxFooter();
$db->close();
