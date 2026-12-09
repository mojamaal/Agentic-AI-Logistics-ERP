<?php
/** Shared report filters: period, branch, employee (job owner), customer, mode, direction, origin, destination. */
function report_filters(): array
{
    $period = resolve_report_period('this_month');
    $f = ['branch' => input_int($_GET, 'branch'), 'owner' => input_int($_GET, 'owner'), 'customer' => input_int($_GET, 'customer'), 'mode' => input($_GET, 'mode'), 'dir' => input($_GET, 'dir'), 'origin' => input_int($_GET, 'origin'), 'dest' => input_int($_GET, 'dest')];
    $p = []; $w = shipment_scope($p, 's') . created_between($period, $p);
    if ($f['branch'] && can('branches.all')) { $w .= ' AND s.branch_id = :fb'; $p[':fb'] = $f['branch']; }
    if ($f['owner']) { $w .= ' AND s.owner_id = :fo'; $p[':fo'] = $f['owner']; }
    if ($f['customer']) { $w .= ' AND s.customer_id = :fc'; $p[':fc'] = $f['customer']; }
    if ($f['mode'] && isset(modes()[$f['mode']])) { $w .= ' AND s.mode = :fm'; $p[':fm'] = $f['mode']; }
    if ($f['dir'] && isset(directions()[$f['dir']])) { $w .= ' AND s.direction = :fd'; $p[':fd'] = $f['dir']; }
    if ($f['origin']) { $w .= ' AND s.origin_port_id = :fog'; $p[':fog'] = $f['origin']; }
    if ($f['dest']) { $w .= ' AND s.dest_port_id = :fde'; $p[':fde'] = $f['dest']; }
    return ['period' => $period, 'f' => $f, 'where' => "s.status <> 'cancelled'" . $w, 'params' => $p];
}

function render_report_filters(array $R): void
{
    $f = $R['f']; render_period_filter($R['period'], array_filter($f));
    echo '<form method="get" class="filter-bar"><input type="hidden" name="from" value="' . e($R['period']['from']) . '"><input type="hidden" name="to" value="' . e($R['period']['to']) . '">';
    if (can('branches.all')) echo '<select class="form-control" name="branch" onchange="this.form.submit()"><option value="">All branches</option>' . pair_options(branch_pairs(), $f['branch']) . '</select>';
    echo '<select class="form-control" name="owner" onchange="this.form.submit()"><option value="">All employees</option>' . pair_options(user_pairs(['operations', 'ops_manager', 'sales', 'sales_manager']), $f['owner']) . '</select>'
        . '<select class="form-control" name="customer" onchange="this.form.submit()"><option value="">All customers</option>' . pair_options(customer_pairs(), $f['customer']) . '</select>'
        . '<select class="form-control" name="mode" onchange="this.form.submit()"><option value="">All modes</option>' . pair_options(modes(), $f['mode']) . '</select>'
        . '<select class="form-control" name="dir" onchange="this.form.submit()"><option value="">Import &amp; export</option>' . pair_options(directions(), $f['dir']) . '</select>'
        . '<select class="form-control" name="origin" onchange="this.form.submit()"><option value="">Any origin</option>' . pair_options(port_pairs(), $f['origin']) . '</select>'
        . '<select class="form-control" name="dest" onchange="this.form.submit()"><option value="">Any destination</option>' . pair_options(port_pairs(), $f['dest']) . '</select></form>';
}
