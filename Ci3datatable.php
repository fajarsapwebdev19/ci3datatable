<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Ci3datatable
{
    protected $ci;
    protected $db;

    protected $mode = 'builder';
    protected $builder = null;
    protected $rawSql = '';
    protected $rawBindings = [];

    protected $columns = [];
    protected $searchable = [];
    protected $orderable = [];
    protected $columnMap = [];

    protected $addColumns = [];
    protected $editColumns = [];
    protected $rawColumns = [];

    protected $filterColumns = [];
    protected $orderColumns = [];
    protected $searchValueColumns = [];
    protected $dateColumns = [];

    protected $indexColumn = null;
    protected $request = [];

    protected $maxLength = null; // null = unlimited

    public function __construct()
    {
        $this->ci =& get_instance();
        $this->db = $this->ci->db;

        $request = [];

        $get = $this->ci->input->get(NULL, false);
        if (is_array($get)) {
            $request = array_merge($request, $get);
        }

        $post = $this->ci->input->post(NULL, false);
        if (is_array($post)) {
            $request = array_merge($request, $post);
        }

        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $json = json_decode($rawInput, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                $request = array_merge($request, $json);
            }
        }

        $this->request = $request;
    }

    public function of($query)
    {
        if (is_string($query)) {
            $this->mode = 'raw';
            $this->rawSql = trim($query);
        } else {
            $this->mode = 'builder';
            $this->builder = clone $query;
        }

        return $this;
    }

    public function rawBindings(array $bindings = [])
    {
        $this->rawBindings = $bindings;
        return $this;
    }

    public function columns(array $columns = [])
    {
        $this->columns = array_values($columns);
        return $this;
    }

    public function searchable(array $columns = [])
    {
        $this->searchable = array_values($columns);
        return $this;
    }

    public function orderable(array $columns = [])
    {
        $this->orderable = array_values($columns);
        return $this;
    }

    public function columnMap(array $map = [])
    {
        $this->columnMap = $map;
        return $this;
    }

    public function indexColumn($column = 'no')
    {
        $this->indexColumn = $column;
        return $this;
    }

    public function maxLength($length = null)
    {
        if ($length === null || intval($length) === -1) {
            $this->maxLength = null;
            return $this;
        }

        $length = intval($length);
        $this->maxLength = $length < 1 ? 500 : $length;

        return $this;
    }

    public function addColumn($name, callable $callback)
    {
        $this->addColumns[$name] = $callback;
        return $this;
    }

    public function editColumn($name, callable $callback)
    {
        $this->editColumns[$name] = $callback;
        return $this;
    }

    public function rawColumns(array $columns = [])
    {
        $this->rawColumns = array_values($columns);
        return $this;
    }

    public function filterColumn($column, callable $callback)
    {
        $this->filterColumns[$column] = $callback;
        return $this;
    }

    public function orderColumn($column, callable $callback)
    {
        $this->orderColumns[$column] = $callback;
        return $this;
    }

    public function searchValue($column, callable $callback)
    {
        $this->searchValueColumns[$column] = $callback;
        return $this;
    }

    public function dateColumn($column, $displayFormat = 'd/m/Y', $dbFormat = 'Y-m-d')
    {
        $this->dateColumns[$column] = [
            'display' => $displayFormat,
            'db'      => $dbFormat,
        ];

        $this->editColumn($column, function ($row) use ($column, $displayFormat) {
            if (!isset($row->{$column}) || $row->{$column} === null || $row->{$column} === '') {
                return '';
            }

            $time = strtotime($row->{$column});

            return $time ? date($displayFormat, $time) : '';
        });

        return $this;
    }

    public function toJson()
    {
        $draw   = $this->intInput('draw', 1);
        $start  = max(0, $this->intInput('start', 0));
        $length = $this->getLength();

        $recordsTotal = $this->countTotal();

        $query = $this->makeQuery();

        $this->applySearch($query);
        $this->applyColumnSearch($query);

        $recordsFiltered = $this->countFiltered($query);

        $this->applyOrder($query);
        $this->applyLimit($query, $start, $length);

        $rows = $this->getRows($query);

        $response = [
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $this->transformRows($rows, $start),
        ];

        return $this->ci->output
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
    }

    protected function getLength()
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            return null;
        }

        $raw = $this->request['length'] ?? 10;

        if (is_array($raw)) {
            return 10;
        }

        $raw = trim((string) $raw);

        if ($raw === '-1') {
            return null;
        }

        $length = intval($raw);

        if ($length <= 0) {
            return 10;
        }

        if ($this->maxLength !== null && $length > $this->maxLength) {
            return $this->maxLength;
        }

        return $length;
    }

    protected function makeQuery()
    {
        if ($this->mode === 'builder') {
            return clone $this->builder;
        }

        return [
            'sql'      => "SELECT * FROM ({$this->rawSql}) AS dt",
            'where'    => [],
            'order'    => '',
            'limit'    => '',
            'bindings' => $this->rawBindings,
        ];
    }

    protected function countTotal()
    {
        if ($this->mode === 'builder') {
            $query = clone $this->builder;
            $sql = $query->get_compiled_select();

            $row = $this->db
                ->query("SELECT COUNT(*) AS total FROM ({$sql}) AS dt_total")
                ->row();

            return intval($row->total ?? 0);
        }

        $sql = "SELECT COUNT(*) AS total FROM ({$this->rawSql}) AS dt_total";
        $row = $this->db->query($sql, $this->rawBindings)->row();

        return intval($row->total ?? 0);
    }

    protected function countFiltered($query)
    {
        if ($this->mode === 'builder') {
            $clone = clone $query;
            $sql = $clone->get_compiled_select();

            $row = $this->db
                ->query("SELECT COUNT(*) AS total FROM ({$sql}) AS dt_filtered")
                ->row();

            return intval($row->total ?? 0);
        }

        $sql = "SELECT COUNT(*) AS total FROM ({$this->buildRawSql($query, false, false)}) AS dt_count";
        $row = $this->db->query($sql, $query['bindings'])->row();

        return intval($row->total ?? 0);
    }

    protected function applySearch(&$query)
    {
        $keyword = $this->searchKeyword();

        if ($keyword === '') {
            return;
        }

        if ($this->mode === 'builder') {
            $this->applyBuilderSearch($query, $keyword);
            return;
        }

        $this->applyRawSearch($query, $keyword);
    }

    protected function applyBuilderSearch(&$query, $keyword)
    {
        if (empty($this->searchable)) {
            return;
        }

        $query->group_start();

        foreach ($this->searchable as $column) {
            if (!$this->isAllowedSearchColumn($column)) {
                continue;
            }

            $dbColumn = $this->dbColumn($column);

            if (isset($this->filterColumns[$column])) {
                call_user_func($this->filterColumns[$column], $query, $keyword);
                continue;
            }

            if (isset($this->dateColumns[$column])) {
                $this->applyBuilderDateSearch($query, $dbColumn, $keyword);
                continue;
            }

            if (isset($this->searchValueColumns[$column])) {
                $value = call_user_func($this->searchValueColumns[$column], $keyword);

                if ($value !== null && $value !== '') {
                    $query->or_where($dbColumn, $value);
                }

                continue;
            }

            foreach ($this->searchVariants($keyword) as $variant) {
                $query->or_like($dbColumn, $variant);
            }
        }

        $query->group_end();
    }

    protected function applyRawSearch(&$query, $keyword)
    {
        if (empty($this->searchable)) {
            return;
        }

        $conditions = [];

        foreach ($this->searchable as $column) {
            if (!$this->isAllowedSearchColumn($column)) {
                continue;
            }

            $dbColumn = $this->safeRawColumn($this->dbColumn($column));

            if (!$dbColumn) {
                continue;
            }

            if (isset($this->dateColumns[$column])) {
                $dateCondition = $this->rawDateCondition($dbColumn, $keyword);

                if ($dateCondition) {
                    $conditions[] = $dateCondition;
                }

                continue;
            }

            if (isset($this->searchValueColumns[$column])) {
                $value = call_user_func($this->searchValueColumns[$column], $keyword);

                if ($value !== null && $value !== '') {
                    $conditions[] = "{$dbColumn} = " . $this->db->escape($value);
                }

                continue;
            }

            foreach ($this->searchVariants($keyword) as $variant) {
                $escaped = $this->db->escape_like_str($variant);
                $conditions[] = "{$dbColumn} LIKE '%{$escaped}%'";
            }
        }

        if (!empty($conditions)) {
            $query['where'][] = '(' . implode(' OR ', $conditions) . ')';
        }
    }

    protected function applyColumnSearch(&$query)
    {
        $columnsRequest = $this->request['columns'] ?? [];

        if (empty($columnsRequest) || !is_array($columnsRequest)) {
            return;
        }

        foreach ($columnsRequest as $index => $item) {
            $column = $this->requestColumn($index);

            if (!$column || !$this->isAllowedSearchColumn($column)) {
                continue;
            }

            $keyword = $item['search']['value'] ?? '';

            if (is_array($keyword)) {
                continue;
            }

            $keyword = trim((string) $keyword);

            if ($keyword === '') {
                continue;
            }

            if ($this->mode === 'builder') {
                $this->applyBuilderColumnSearch($query, $column, $keyword);
            } else {
                $this->applyRawColumnSearch($query, $column, $keyword);
            }
        }
    }

    protected function applyBuilderColumnSearch(&$query, $column, $keyword)
    {
        $dbColumn = $this->dbColumn($column);

        if (isset($this->filterColumns[$column])) {
            call_user_func($this->filterColumns[$column], $query, $keyword);
            return;
        }

        if (isset($this->dateColumns[$column])) {
            $this->applyBuilderDateSearch($query, $dbColumn, $keyword);
            return;
        }

        if (isset($this->searchValueColumns[$column])) {
            $value = call_user_func($this->searchValueColumns[$column], $keyword);

            if ($value !== null && $value !== '') {
                $query->where($dbColumn, $value);
            }

            return;
        }

        $query->group_start();

        foreach ($this->searchVariants($keyword) as $variant) {
            $query->or_like($dbColumn, $variant);
        }

        $query->group_end();
    }

    protected function applyRawColumnSearch(&$query, $column, $keyword)
    {
        $dbColumn = $this->safeRawColumn($this->dbColumn($column));

        if (!$dbColumn) {
            return;
        }

        if (isset($this->dateColumns[$column])) {
            $dateCondition = $this->rawDateCondition($dbColumn, $keyword);

            if ($dateCondition) {
                $query['where'][] = $dateCondition;
            }

            return;
        }

        if (isset($this->searchValueColumns[$column])) {
            $value = call_user_func($this->searchValueColumns[$column], $keyword);

            if ($value !== null && $value !== '') {
                $query['where'][] = "{$dbColumn} = " . $this->db->escape($value);
            }

            return;
        }

        $conditions = [];

        foreach ($this->searchVariants($keyword) as $variant) {
            $escaped = $this->db->escape_like_str($variant);
            $conditions[] = "{$dbColumn} LIKE '%{$escaped}%'";
        }

        if (!empty($conditions)) {
            $query['where'][] = '(' . implode(' OR ', $conditions) . ')';
        }
    }

    protected function applyBuilderDateSearch(&$query, $column, $keyword)
    {
        $query->group_start();

        foreach ($this->searchVariants($keyword) as $variant) {
            $query->or_like($column, $variant);
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $keyword)) {
            $date = DateTime::createFromFormat('d/m/Y', $keyword);

            if ($date) {
                $query->or_where($column, $date->format('Y-m-d'));
            }
        }

        if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $keyword)) {
            $date = DateTime::createFromFormat('d-m-Y', $keyword);

            if ($date) {
                $query->or_where($column, $date->format('Y-m-d'));
            }
        }

        if (preg_match('/^\d{2}\/\d{4}$/', $keyword)) {
            list($month, $year) = explode('/', $keyword);

            $query->or_group_start();
            $query->where("MONTH({$column}) =", intval($month), false);
            $query->where("YEAR({$column}) =", intval($year), false);
            $query->group_end();
        }

        if (preg_match('/^\d{4}$/', $keyword)) {
            $query->or_where("YEAR({$column}) =", intval($keyword), false);
        }

        $query->group_end();
    }

    protected function rawDateCondition($column, $keyword)
    {
        $conditions = [];

        foreach ($this->searchVariants($keyword) as $variant) {
            $escaped = $this->db->escape_like_str($variant);
            $conditions[] = "{$column} LIKE '%{$escaped}%'";
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $keyword)) {
            $date = DateTime::createFromFormat('d/m/Y', $keyword);

            if ($date) {
                $conditions[] = "{$column} = " . $this->db->escape($date->format('Y-m-d'));
            }
        }

        if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $keyword)) {
            $date = DateTime::createFromFormat('d-m-Y', $keyword);

            if ($date) {
                $conditions[] = "{$column} = " . $this->db->escape($date->format('Y-m-d'));
            }
        }

        if (preg_match('/^\d{2}\/\d{4}$/', $keyword)) {
            list($month, $year) = explode('/', $keyword);
            $conditions[] = "(MONTH({$column}) = " . intval($month) . " AND YEAR({$column}) = " . intval($year) . ")";
        }

        if (preg_match('/^\d{4}$/', $keyword)) {
            $conditions[] = "YEAR({$column}) = " . intval($keyword);
        }

        return empty($conditions) ? '' : '(' . implode(' OR ', array_unique($conditions)) . ')';
    }

    protected function searchVariants($keyword)
    {
        $variants = [];

        $keyword = trim((string) $keyword);

        if ($keyword !== '') {
            $variants[] = $keyword;
        }

        $numericOnly = preg_replace('/[^0-9]/', '', $keyword);

        if ($numericOnly !== '' && $numericOnly !== $keyword) {
            $variants[] = $numericOnly;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $keyword)) {
            $value = str_replace('.', '', $keyword);
            $value = str_replace(',', '.', $value);
            $variants[] = $value;
        }

        if (preg_match('/^\d{1,3}(,\d{3})+\.\d+$/', $keyword)) {
            $value = str_replace(',', '', $keyword);
            $variants[] = $value;
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $keyword)) {
            $date = DateTime::createFromFormat('d/m/Y', $keyword);

            if ($date) {
                $variants[] = $date->format('Y-m-d');
            }
        }

        if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $keyword)) {
            $date = DateTime::createFromFormat('d-m-Y', $keyword);

            if ($date) {
                $variants[] = $date->format('Y-m-d');
            }
        }

        if (preg_match('/^\d{2}\/\d{4}$/', $keyword)) {
            list($month, $year) = explode('/', $keyword);
            $variants[] = $year . '-' . $month;
        }

        return array_values(array_unique(array_filter($variants, function ($value) {
            return $value !== null && $value !== '';
        })));
    }

    protected function applyOrder(&$query)
    {
        $orders = $this->request['order'] ?? [];

        if (empty($orders) || !is_array($orders)) {
            return;
        }

        if ($this->mode === 'builder') {
            $this->applyBuilderOrder($query, $orders);
            return;
        }

        $this->applyRawOrder($query, $orders);
    }

    protected function applyBuilderOrder(&$query, $orders)
    {
        foreach ($orders as $order) {
            $index = intval($order['column'] ?? -1);
            $dir = strtolower($order['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

            $column = $this->requestColumn($index);

            if (!$this->isAllowedOrderColumn($column)) {
                continue;
            }

            if (isset($this->orderColumns[$column])) {
                call_user_func($this->orderColumns[$column], $query, $dir);
                continue;
            }

            $query->order_by($this->dbColumn($column), $dir);
        }
    }

    protected function applyRawOrder(&$query, $orders)
    {
        $orderBy = [];

        foreach ($orders as $order) {
            $index = intval($order['column'] ?? -1);
            $dir = strtolower($order['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

            $column = $this->requestColumn($index);

            if (!$this->isAllowedOrderColumn($column)) {
                continue;
            }

            $dbColumn = $this->safeRawColumn($this->dbColumn($column));

            if (!$dbColumn) {
                continue;
            }

            $orderBy[] = "{$dbColumn} {$dir}";
        }

        if (!empty($orderBy)) {
            $query['order'] = ' ORDER BY ' . implode(', ', $orderBy);
        }
    }

    protected function applyLimit(&$query, $start, $length)
    {
        if ($length === null) {
            return;
        }

        $start  = max(0, intval($start));
        $length = intval($length);

        if ($length < 1) {
            $length = 10;
        }

        if ($this->mode === 'builder') {
            $query->limit($length, $start);
            return;
        }

        $query['limit'] = ' LIMIT ' . $start . ', ' . $length;
    }

    protected function getRows($query)
    {
        if ($this->mode === 'builder') {
            return $query->get()->result();
        }

        $sql = $this->buildRawSql($query, true, true);

        return $this->db->query($sql, $query['bindings'])->result();
    }

    protected function buildRawSql($query, $withOrder = true, $withLimit = true)
    {
        $sql = $query['sql'];

        if (!empty($query['where'])) {
            $sql .= ' WHERE ' . implode(' AND ', $query['where']);
        }

        if ($withOrder && !empty($query['order'])) {
            $sql .= $query['order'];
        }

        if ($withLimit && !empty($query['limit'])) {
            $sql .= $query['limit'];
        }

        return $sql;
    }

    protected function transformRows($rows, $start = 0)
    {
        $data = [];
        $number = intval($start) + 1;

        foreach ($rows as $row) {
            $item = [];

            if ($this->indexColumn) {
                $item[$this->indexColumn] = $number++;
            }

            foreach ($this->columns as $column) {
                if ($this->isAddColumnOnly($column)) {
                    continue;
                }

                $value = isset($row->{$column}) ? $row->{$column} : '';

                if (isset($this->editColumns[$column])) {
                    $value = call_user_func($this->editColumns[$column], $row);
                }

                $item[$column] = $this->escapeOutput($column, $value);
            }

            foreach ($this->addColumns as $name => $callback) {
                $value = call_user_func($callback, $row);
                $item[$name] = $this->escapeOutput($name, $value);
            }

            $data[] = $item;
        }

        return $data;
    }

    protected function escapeOutput($column, $value)
    {
        if (in_array($column, $this->rawColumns, true)) {
            return $value;
        }

        if (is_array($value) || is_object($value)) {
            return $value;
        }

        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    protected function requestColumn($index)
    {
        $column = $this->request['columns'][$index]['data'] ?? null;

        if (!$column || is_array($column)) {
            return null;
        }

        $column = trim((string) $column);

        if (!in_array($column, $this->columns, true)) {
            return null;
        }

        return $column;
    }

    protected function dbColumn($column)
    {
        return $this->columnMap[$column] ?? $column;
    }

    protected function isAllowedSearchColumn($column)
    {
        return $column && in_array($column, $this->searchable, true);
    }

    protected function isAllowedOrderColumn($column)
    {
        return $column && in_array($column, $this->orderable, true);
    }

    protected function isAddColumnOnly($column)
    {
        return isset($this->addColumns[$column]) && !isset($this->editColumns[$column]);
    }

    protected function safeRawColumn($column)
    {
        $column = trim($column);

        if ($column === '') {
            return '';
        }

        if (!preg_match('/^[a-zA-Z0-9_\.]+$/', $column)) {
            return '';
        }

        return $column;
    }

    protected function searchKeyword()
    {
        $keyword = $this->request['search']['value'] ?? '';

        if (is_array($keyword)) {
            return '';
        }

        $keyword = trim((string) $keyword);

        if (strlen($keyword) > 200) {
            $keyword = substr($keyword, 0, 200);
        }

        return $keyword;
    }

    protected function intInput($key, $default = 0)
    {
        if (!isset($this->request[$key])) {
            return $default;
        }

        if (is_array($this->request[$key])) {
            return $default;
        }

        return intval($this->request[$key]);
    }
}