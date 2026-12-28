<?php
require 'src/contract/StoreCacheInterface.php';
require 'src/RouteTable.php';
$table = (new ReflectionClass(Tars\registry\RouteTable::class))->newInstanceWithoutConstructor();
$table->swooleTable = new class {
    private $rows = [];
    public function set($key, $row) { $this->rows[$key] = $row; }
    public function get($key) { return $this->rows[$key] ?? false; }
};
$route = ['host' => '127.0.0.1', 'port' => 1234];
$table->setRouteInfo('Demo', $route);
if ($table->getRouteInfo('Demo')['routeInfo'] !== $route || $table->getRouteInfo('missing') !== []) {
    throw new RuntimeException('Route cache round trip failed');
}

require 'src/QueryFWrapper.php';
Tars\registry\QueryFWrapper::initStoreCache($table);
$source = new class {
    public $calls = 0;
    public function findObjectById($id) {
        ++$this->calls;
        return [['host' => '127.0.0.1', 'port' => 9000 + $this->calls, 'timeout' => 500, 'istcp' => 1]];
    }
};
$query = new class($source) extends Tars\registry\QueryFWrapper {
    public function __construct($source) {
        $this->_queryF = $source;
        $this->_refreshInterval = 60000;
    }
    public function expire() { $this->_refreshInterval = 0; }
};
$first = $query->findObjectById('Service');
if ($first[0]['iPort'] !== 9001 || $first !== $query->findObjectById('Service') || $source->calls !== 1) {
    throw new RuntimeException('Expected a cache hit');
}
$query->expire();
if ($query->findObjectById('Service')[0]['iPort'] !== 9002) throw new RuntimeException('Stale route');
