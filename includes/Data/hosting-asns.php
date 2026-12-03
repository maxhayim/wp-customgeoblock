<?php
/**
 * Suggested hosting / cloud ASNs. NOT applied automatically: administrators
 * can insert them into the hosting ASN list. Being on a hosting network is not
 * proof of VPN use; CustomGeoBlock reports these as "datacenter", and only as
 * "VPN suspected" if the administrator opts in.
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;

return array(
	16509  => 'Amazon (AWS)',
	14618  => 'Amazon (AWS)',
	8075   => 'Microsoft (Azure)',
	396982 => 'Google Cloud',
	14061  => 'DigitalOcean',
	16276  => 'OVH',
	24940  => 'Hetzner',
	63949  => 'Akamai Connected Cloud (Linode)',
	20473  => 'Vultr (The Constant Company)',
	51167  => 'Contabo',
	12876  => 'Scaleway',
	45102  => 'Alibaba Cloud',
	132203 => 'Tencent Cloud',
	31898  => 'Oracle Cloud',
	60781  => 'Leaseweb',
	36352  => 'ColoCrossing',
	9009   => 'M247',
);
