<?php

namespace App\Http\Requests;

/**
 * The update rules match the store rules today; the class stays separate
 * because the ADR-0029 contract names one FormRequest per mutation route,
 * and real resources drift the two apart (unique ignoring the record, etc.).
 */
class UpdateProjectRequest extends StoreProjectRequest {}
