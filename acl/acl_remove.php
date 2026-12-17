<?php

use OpenEMR\Gacl\GaclApi;

$acl = new GaclApi();
$sectionId = $acl->get_object_section_section_id('SOAP Note Tools', 'soap_tools', 'ACO');

if ($sectionId !== false && $sectionId !== null && !$acl->del_object_section($sectionId, 'ACO', true)) {
    throw new RuntimeException('Unable to remove the SOAP Note Tools ACL section.');
}
