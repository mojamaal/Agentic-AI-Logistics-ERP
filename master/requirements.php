<?php
require_once __DIR__ . '/../includes/bootstrap.php';
crud_page([
    'table' => 'document_requirements', 'entity' => 'doc_requirement', 'title' => 'Required documents', 'subtitle' => 'Documents every import / export job must have. Missing documents raise alerts as the departure, arrival or clearance date approaches.', 'singular' => 'Requirement', 'icon' => 'file-check',
    'perm' => 'masterdata.manage', 'view_perm' => 'masterdata.manage', 'nav' => 'nav_master', 'order' => 't.direction, t.mode, t.doc_type', 'can_delete' => true,
    'filters' => [['direction', 'Import & export', 't.direction', ['import' => 'Import', 'export' => 'Export']]],
    'columns' => [['direction', 'Direction', 'badge'], ['mode', 'Mode', 'text', 'fmt' => fn($r) => $r['mode'] === 'all' ? 'All modes' : e(mode_label($r['mode']))], ['doc_type', 'Document', 'text', 'fmt' => fn($r) => e(doc_types()[$r['doc_type']] ?? $r['doc_type'])], ['needed_by', 'Needed by', 'text', 'fmt' => fn($r) => e(ucfirst($r['needed_by']))], ['is_active', 'Active', 'bool']],
    'fields' => [
        ['name' => 'direction', 'label' => 'Direction', 'type' => 'select', 'options' => ['import' => 'Import', 'export' => 'Export'], 'required' => true],
        ['name' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => ['all' => 'All modes', 'sea' => 'Sea', 'air' => 'Air', 'road' => 'Road'], 'required' => true],
        ['name' => 'doc_type', 'label' => 'Document', 'type' => 'select', 'options' => 'doc_types', 'required' => true],
        ['name' => 'needed_by', 'label' => 'Needed by (stage)', 'type' => 'select', 'options' => ['booking' => 'Booking', 'departure' => 'Departure', 'arrival' => 'Arrival', 'clearance' => 'Customs clearance'], 'required' => true],
    ],
]);
