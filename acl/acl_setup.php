<?php

use OpenEMR\Common\Acl\AclExtended;
use OpenEMR\Gacl\GaclApi;

$sectionName = 'soap_tools';
$sectionTitle = 'SOAP Note Tools';

AclExtended::addObjectSectionAcl($sectionName, $sectionTitle);
AclExtended::addObjectAcl($sectionName, $sectionTitle, 'soap_note_refine', 'Refine SOAP notes');

$acl = new GaclApi();
if (
    !$acl->get_object_section_section_id($sectionTitle, $sectionName, 'ACO')
    || !$acl->get_object_id($sectionName, 'soap_note_refine', 'ACO')
) {
    throw new RuntimeException('Unable to verify the SOAP Note Tools ACL registration.');
}
