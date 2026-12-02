<?php

namespace App\Http\Requests;

/** No project_id: the parent comes from the route and an update never reparents. */
class UpdateProjectWorkItemRequest extends StoreProjectWorkItemRequest {}
