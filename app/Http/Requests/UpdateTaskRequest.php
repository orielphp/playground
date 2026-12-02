<?php

namespace App\Http\Requests;

/** The relation manager's update guard: today the store rules, kept a class of its own because an update's rules drift from a create's. */
class UpdateTaskRequest extends StoreTaskRequest {}
