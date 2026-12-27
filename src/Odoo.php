<?php

/**
 * Project: LaravelOdoo.
 * User: AdaptIT
 * Email: darshan@adptit.co.uk
 * Date: 2022-09-08
 */

namespace AdaptIT\LaravelOdoo;

use AdaptIT\LaravelOdoo\Exceptions\OdooException;
use Illuminate\Support\Collection;
use ripcord;


class Odoo
{

    /**
     * Common client
     *
     * @var string
     */
    public $common;

    /**
     * Object client
     *
     * @var string
     */
    public $object;

    /**
     * Odoo User identifier
     *
     * @var integer
     */
    protected $uid;


    /**
     * DB Name
     *
     * @var string
     */
    protected $db;

    /**
     * Host Name
     *
     * @var string
     */
    protected $host;

    /**
     * DB Username
     *
     * @var string
     */
    protected $username;


    /**
     * DB Password
     *
     * @var string
     */
    protected $password;

    /**
     * API host suffix
     *
     * @var string
     */
    protected $suffix = '/xmlrpc/';


    /**
     * Common endpoint
     * meta-calls which don't require authentication
     *
     * @var string
     */
    protected $commonEndPoint = 'common';

    /**
     * Object endpoint
     *
     * @var string
     */
    protected $objectEndPoint = 'object';


    /**
     * Where Condition
     *
     * @var array
     */
    protected $condition;

    /**
     * Offset
     *
     * @var integer
     */
    protected $offset;

    /**
     * Limit
     * available to only retrieve a subset of all matched records
     *
     * @var integer
     */
    protected $limit;

    /**
     * fields to be requested
     *
     * @var array
     */
    protected $fields;

    /**
     * Sort order, for example "name asc, id desc"
     *
     * @var string
     */
    protected $order;

    /**
     * Odoo context, for example ['lang' => 'fr_FR']
     *
     * @var array
     */
    protected $context = [];

    /**
     * API key. When it is set, the JSON-2 API of Odoo 19 and later is used
     * instead of XML-RPC.
     *
     * @var string
     */
    protected $apiKey;

    /**
     * Seconds to wait for an answer of the JSON-2 API
     *
     * @var integer
     */
    protected $timeout = 30;


    /**
     * Create a new Odoo instance
     *
     * @param string|array|null $connection name of a connection in the config, or
     *        the settings themselves, which also works without Laravel
     */
    function __construct($connection = null)
    {
        $this->loadConfigData($connection);
    }

    /**
     * Use another Odoo server from the "connections" list in the config.
     * Returns a new instance, so two servers can be used side by side.
     *
     * @param string $name
     * @return static
     * @throws OdooException
     */
    public function connection($name)
    {
        return new static($name);
    }

    /**
     * Set the Odoo context for every following call on this instance,
     * for example ['lang' => 'fr_FR'] for translated values.
     *
     * @param array $context
     * @return $this
     */
    public function context(array $context)
    {
        $this->context = $context;

        return $this;
    }

    /**
     * **********
     * API LIST
     * **********
     */

    /**
     * Login to Odoo ERP.
     *
     * @param string $db
     * @param string $username
     * @param string $password
     * @param array $array
     * @return $this
     * @throws OdooException
     */
    public function connect($db = null, $username = null, $password = null, array $array = [])
    {

        $this->db = $db ?: $this->db;
        $this->username = $username ?: $this->username;
        $this->password = $password ?: $this->password;

        if ($this->apiKey) {
            $user = $this->json()->call('res.users', 'context_get');
            $this->uid = isset($user['uid']) ? $user['uid'] : null;

            return $this;
        }

        $this->auth($this->db, $this->username, $this->password, $array);

        return $this;
    }


    /**
     * Check access rights on a model.
     * return true or a string with the error.
     *
     * @param string $permission
     * @param string $model
     * @param bool $withExceptions
     * @return string|true
     */
    public function can($permission, $model, $withExceptions = false)
    {
        if ($this->apiKey) {
            $can = $this->json()->call($model, 'has_access', [], ['operation' => is_array($permission) ? reset($permission) : $permission]);

            if (!$can && $withExceptions)
                throw new OdooException("You are not allowed to do this on [$model].");

            return $can;
        }

        //Prevent user forgetting connect with the ERP.
        $this->autoConnect();

        if (!is_array($permission)) $permission = [$permission];

        $can = collect($this->object->execute_kw(
            $this->db,
            $this->uid,
            $this->password,
            $model,
            'check_access_rights',
            $permission,
            array('raise_exception' => $withExceptions)
        ));

        return $this->makeResponse($can, 0, 'boolean');
    }


    /**
     * Set condition for search query
     *
     * @param string $field
     * @param string $operator
     * @param string $value
     * @return $this
     */
    public function where($field, $operator, $value = null)
    {
        if (func_num_args() === 2)
            $new = [$field, '=', $operator];
        else
            $new = func_get_args();

        $this->condition[0][] = $new;

        return $this;
    }


    /**
     * Limit helps to only retrieve a subset of all matched records
     * second parameter, offset to start from that value.
     *
     * @param int $limit
     * @param int $offset
     * @return $this
     */
    public function limit($limit, $offset = 0)
    {
        $this->limit = $limit;
        $this->offset = $offset;

        return $this;
    }

    /**
     * Sort the records. Call it again to add a second field.
     *
     * @param string $field
     * @param string $direction asc or desc
     * @return $this
     * @throws OdooException
     */
    public function orderBy($field, $direction = 'asc')
    {
        $direction = strtolower($direction);

        if (!in_array($direction, ['asc', 'desc'], true))
            throw new OdooException('Order direction must be "asc" or "desc".');

        $this->order = ($this->order ? $this->order . ', ' : '') . $field . ' ' . $direction;

        return $this;
    }

    /**
     * Set fields to retrieve.
     *
     * @param array $fields
     * @return $this
     */
    public function fields($fields)
    {
        $this->fields = is_array($fields) ? $fields : func_get_args();

        return $this;
    }

    /**
     * Get the ids of the models.
     *
     * @param string $model
     * @return Collection
     * @throws OdooException
     */
    public function search($model)
    {
        $method = 'search';

        $condition = $this->condition ?: [[]];

        $params = $this->buildParams('limit', 'offset');

        if ($this->order) $params['order'] = $this->order;

        $result = $this->call($model, $method, $condition, $params);

        //Reset params for future queries.
        $this->resetParams('limit', 'offset', 'condition', 'order');

        return $this->makeResponse($result);
    }


    /**
     * Count the items in a model's table.
     *
     * @param string $model
     * @return integer
     * @throws OdooException
     */
    public function count($model)
    {
        $method = 'search_count';

        $condition = $this->condition ?: [[]];

        $result = $this->call($model, $method, $condition);

        //Reset params for future queries.
        $this->resetParams('condition');

        return $this->makeResponse($result, 0);
    }

    /**
     * Get a list of records.
     *
     * @param string $model
     * @return Collection
     * @throws OdooException
     */
    public function get($model)
    {
        //One call, so records can't change between searching and reading.
        if ($this->apiKey) {
            $params = $this->buildParams('fields', 'limit', 'offset', 'order');
            $condition = $this->condition ?: [[]];
            $this->resetParams('fields', 'limit', 'offset', 'order', 'condition');

            return $this->makeResponse($this->call($model, 'search_read', $condition, $params));
        }

        $method = 'read';

        $ids = $this->search($model);

        //If string it can't continue for retrieving models
        //Throw exception with the error.
        if (is_string($ids))
            throw new OdooException($ids);

        $params = $this->buildParams('fields');

        $result = $this->call($model, $method, [$ids->toArray()], $params);

        //Reset params for future queries.
        $this->resetParams('fields');

        return $this->makeResponse($result);
    }


    /**
     * Get the first matching record, or null.
     *
     * @param string $model
     * @return array|null
     * @throws OdooException
     */
    public function first($model)
    {
        return $this->limit(1, $this->offset ?: 0)->get($model)->first();
    }

    /**
     * Get one record by its id, or null if it does not exist.
     *
     * @param string $model
     * @param int $id
     * @return array|null
     * @throws OdooException
     */
    public function find($model, $id)
    {
        return $this->where('id', '=', (int) $id)->first($model);
    }

    /**
     * Go through many records in small groups, ordered by id.
     * Return false from the callback to stop.
     *
     * @param string $model
     * @param int $size
     * @param callable $callback receives a Collection of records
     * @return void
     * @throws OdooException
     */
    public function chunk($model, $size, callable $callback)
    {
        $condition = $this->condition;
        $fields = $this->fields;
        $lastId = 0;

        do {
            //Starting after the last id stays correct when the callback changes records.
            $this->condition = $condition;
            $this->fields = $fields;
            $this->order = null;

            $records = $this->where('id', '>', $lastId)->orderBy('id')->limit($size)->get($model);

            if ($records->isEmpty() || $callback($records) === false) return;

            $lastId = $records->last()['id'];
        } while ($records->count() >= $size);
    }

    /**
     * Retrieve Odoo version.
     * If key passed it returns the key value of the collection
     * No need authentication
     *
     * @param string $key
     * @return Collection|string
     */
    public function version($key = null)
    {
        if ($this->apiKey)
            return $this->makeResponse(collect($this->json()->version()), $key);

        $urlCommon = $this->setApiEndPoint($this->commonEndPoint);

        $version = collect($this->getClient($urlCommon)->version());

        return $this->makeResponse($version, $key);
    }

    /**
     * Get a collection of fields of a model table.
     *
     * @param string $model
     * @return Collection
     */
    public function fieldsOf($model)
    {
        $method = 'fields_get';

        $result = $this->call($model, $method, []);


        return $this->makeResponse($result);
    }

    /**
     * Create a single record and return its database identifier.
     *
     * @param string $model
     * @param array $data
     * @return integer
     */
    public function create($model, array $data)
    {
        $method = 'create';

        $result = $this->call($model, $method, $this->apiKey ? [[$data]] : [$data]);


        return $this->makeResponse($result, 0);
    }

    /**
     * Create several records in one call and return their ids.
     *
     * @param string $model
     * @param array $records list of records
     * @return Collection
     * @throws OdooException
     */
    public function createMany($model, array $records)
    {
        return $this->makeResponse($this->call($model, 'create', [array_values($records)]));
    }

    /**
     * Update one or more records.
     * returns true except when an error happened.
     *
     * @param string $model
     * @param array $data
     * @return true|string
     * @throws OdooException
     */
    public function update($model, array $data)
    {
        if ($this->hasNotProvided($this->condition))
            return "To prevent updating all records you must provide at least one condition. Using where method would solve this.";

        $method = 'write';

        $ids = $this->search($model);

        //If string it can't continue for retrieving models
        //Throw exception with the error.
        if (is_string($ids))
            throw new OdooException($ids);

        $result = $this->call($model, $method, [$ids->toArray(), $data]);

        return $this->makeResponse($result, 0);
    }

    /**
     * Remove a record by Id or Ids.
     * returns true except when an error happened.
     *
     * @param string $model
     * @param array|Collection|int $id
     * @return true|string
     */
    public function deleteById($model, $id)
    {
        if ($id instanceof Collection)
            $id = $id->toArray();

        $method = 'unlink';

        $result = $this->call($model, $method, [$id]);

        return $this->makeResponse($result, 0);
    }

    /**
     * Remove one or a group of records.
     * returns true except when an error happened.
     *
     * @param string $model
     * @return true|string
     * @throws OdooException
     */
    public function delete($model)
    {
        if ($this->hasNotProvided($this->condition))
            return "To prevent deleting all records you must provide at least one condition. Using where method would solve this.";

        $ids = $this->search($model);

        //If string it can't continue for retrieving models
        //Throw exception with the error.
        if (is_string($ids))
            throw new OdooException($ids);

        return $this->deleteById($model, $ids);
    }

    /**
     * Call any method of a model: call($model, $method, $arguments, $namedArguments).
     * For example call('sale.order', 'action_confirm', [[5]]).
     *
     * @param $params
     * @return Collection
     * @throws OdooException
     */
    public function call($params)
    {
        if ($this->apiKey) {
            $args = func_get_args() + [null, null, [], []];

            return collect($this->json()->call($args[0], $args[1], $args[2], $args[3], $this->context));
        }

        //Prevent user forgetting connect with the ERP.
        $this->autoConnect();

        $args = array_merge(
            [$this->db, $this->uid, $this->password],
            func_get_args()
        );

        //The 7th argument of execute_kw holds the named parameters.
        if ($this->context) {
            if (!isset($args[5])) $args[5] = [];
            $args[6] = array_merge(['context' => $this->context], isset($args[6]) ? $args[6] : []);
        }

        return collect(call_user_func_array([$this->object, 'execute_kw'], $args));
    }

    /**
     * Get a XML-RPC client
     *
     * @param string $endPoint
     * @return \Ripcord_Client
     */
    public function getClient($endPoint)
    {
        return ripcord::client($endPoint);
    }

    /**
     * **********
     * END API LIST
     * **********
     */


    /**
     * ****************
     * SETTERS
     * ****************
     */

    /**
     * Set host
     *
     * @param string $url.
     * @return $this
     */
    public function host($url)
    {
        $this->host = $url;

        return $this;
    }

    /**
     * Set username
     *
     * @param string $username
     * @return $this
     */
    public function username($username)
    {
        $this->username = $username;

        return $this;
    }

    /**
     * Set password.
     *
     * @param string $password
     * @return $this
     */
    public function password($password)
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Use an API key and the JSON-2 API of Odoo 19 and later.
     *
     * @param string $key
     * @return $this
     */
    public function apiKey($key)
    {
        $this->apiKey = $key;

        return $this;
    }

    /**
     * Set db name.
     *
     * @param string $name
     * @return $this
     */
    public function db($name)
    {
        $this->db = $name;

        return $this;
    }

    /**
     * Set API suffix.
     *
     * @param $name
     * @return $this
     */
    public function apiSuffix($name)
    {
        $this->suffix = $name;

        return $this;
    }

    /**
     * ****************
     * END SETTERS
     * ****************
     */

    /**
     * ****************
     * GETTERS
     * ****************
     */

    /**
     * Get the Odoo user identifier
     *
     * @return integer
     */
    public function getUid()
    {
        return $this->uid;
    }

    /**
     * Get host
     *
     * @return string
     */
    public function getHost()
    {
        return $this->host;
    }

    /**
     * Get db
     *
     * @return string
     */
    public function getDb()
    {
        return $this->db;
    }

    /**
     * Get username
     *
     * @return string
     */
    public function getUserName()
    {
        return $this->username;
    }

    /**
     * Get password
     *
     * @return string
     */
    public function getPassword()
    {
        return $this->password;
    }


    /**
     * ****************
     * END GETTERS
     * ****************
     */

    /**
     * ****************
     * PRIVATE METHODS
     * ****************
     */

    /**
     * Get a client for the JSON-2 API.
     *
     * @return JsonClient
     * @throws OdooException
     */
    private function json()
    {
        if (empty($this->host))
            throw new OdooException('You must provide the odoo host by host setter method');

        return new JsonClient($this->host, $this->db, $this->apiKey, $this->timeout);
    }

    /**
     * Authenticate into Odoo ERP.
     *
     * @param $db
     * @param $username
     * @param $password
     * @param array $array
     * @throws OdooException
     */
    private function auth($db, $username, $password, array $array = [])
    {
        //Prepare urls for different clients
        $urlCommon = $this->setApiEndPoint($this->commonEndPoint);
        $urlActions = $this->setApiEndPoint($this->objectEndPoint);

        //Assign clients by type
        $this->common = $this->getClient($urlCommon);
        $this->object = $this->getClient($urlActions);

        $this->uid = $this->common->authenticate($db, $username, $password, $array);

        if (!is_int($this->uid)) {
            if (is_array($this->uid) && array_key_exists('faultCode', $this->uid))
                throw new OdooException($this->uid['faultCode']);
            else
                throw new OdooException('Unsuccessful Authorization');
        }
    }


    /**
     * Set the Full API endpoint
     *
     * @param string $endPoint
     * @return string
     * @throws OdooException OdooException
     */
    private function setApiEndPoint($endPoint)
    {
        if (empty($this->host))
            throw new OdooException('You must provide the odoo host by host setter method');

        return $this->host . $this->suffix . $endPoint;
    }

    /**
     * Reset extra data to base values
     *
     * @param $params
     */
    private function resetParams($params)
    {
        $keys = is_array($params) ? $params : func_get_args();

        foreach ($keys as $key) {
            if (property_exists($this, $key))
                $this->$key = null;
        }
    }

    /**
     * Create an array based on the passed keys.
     * Those keys are properties of this class.
     *
     * @param $params
     * @return array
     * @internal param $keys
     */
    private function buildParams($params)
    {
        $keys = is_array($params) ? $params : func_get_args();

        $array = [];

        foreach ($keys as $key) {
            if (property_exists($this, $key))
                $array = array_merge($array, [$key => $this->$key]);
        }

        return $array;
    }

    /**
     * Prepare the api response.
     * If there is a faultCode throw an exception.
     * If key passed, returns the value of that key.
     * Otherwise return the provided data.
     *
     * @param Collection $result
     * @param string $key
     * @param null $cast Cast returned data based on this param.
     * @throws OdooException
     * @return mixed
     */
    private function makeResponse($result, $key = null, $cast = null)
    {
        if (array_key_exists('faultCode', $result->toArray())) {
            throw new OdooException($result['faultString']);
        }

        if (!is_null($key) && array_key_exists($key, $result->toArray()))
            $result = $result->get($key);

        if ($cast) settype($result, $cast);

        return $result;
    }

    /**
     * Load data from config file.
     */
    private function loadConfigData($connection = null)
    {
        //Load config data
        $config = is_array($connection) ? $connection : laravelodooConfig();

        if ($connection !== null && !is_array($connection)) {
            if (!isset($config['connections'][$connection]))
                throw new OdooException("Odoo connection [$connection] is not in the config.");

            $config = array_merge($config, $config['connections'][$connection]);
        }


        $this->suffix = array_key_exists('api-suffix', $config) ? $config['api-suffix'] : $this->suffix;
        $this->suffix = laravelodooAddCharacter($this->suffix, '/');

        $this->host = array_key_exists('host', $config) ? $config['host'] : $this->host;
        $this->host = laravelodooRemoveCharacter((string) $this->host, '/');

        $this->db = array_key_exists('db', $config) ? $config['db'] : $this->db;
        $this->username = array_key_exists('username', $config) ? $config['username'] : $this->username;
        $this->password = array_key_exists('password', $config) ? $config['password'] : $this->password;
        $this->apiKey = array_key_exists('api-key', $config) ? $config['api-key'] : $this->apiKey;
        $this->timeout = array_key_exists('timeout', $config) ? $config['timeout'] : $this->timeout;
    }


    /**
     * Check if user has provided a passed parameter.
     * @param $param
     * @return bool
     */
    private function hasNotProvided($param)
    {
        return !$param;
    }

    /**
     * Auto connect with the ERP if there isn't uid.
     */
    private function autoConnect()
    {
        if (!$this->uid) $this->connect();
    }
}
