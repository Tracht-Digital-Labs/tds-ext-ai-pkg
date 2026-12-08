<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

/**
 * A tool call that cannot be done as asked. The message is shown to the model
 * (and through it to the user), so it says what to do instead.
 */
final class ToolError extends \RuntimeException
{
}
