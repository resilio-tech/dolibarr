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
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("accountancy", "bills", "orders", "sendings"));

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

$rows = array();
foreach ($orders as $order) {
	$invoiced = (float) $order->invoiced;
	if ((float) $order->total_ht - $invoiced <= 0) {
		continue;
	}

	$done = 0.0;
	$sqllines = "SELECT total_ht, date_start, date_end FROM ".$db->prefix()."commandedet";
	$sqllines .= " WHERE fk_commande = ".((int) $order->rowid)." AND special_code <> 3";
	$resqllines = $db->query($sqllines);
	if (!$resqllines) {
		dol_print_error($db);
		exit;
	}
	while ($line = $db->fetch_object($resqllines)) {
		$datestart = $line->date_start ?: $order->date_commande;
		$dateend = $line->date_end ?: ($order->date_livraison ?: $datestart);
		$done += accountingAmountDoneByEndOfYear((float) $line->total_ht, $datestart, $dateend, $year);
	}
	$db->free($resqllines);

	$rows[] = array('order' => $order, 'invoiced' => $invoiced, 'lefttoinvoice' => accountingOrderAmountsLeftToInvoice((float) $order->total_ht, $done, $invoiced));
}


/*
 * View
 */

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

llxFooter();
$db->close();
