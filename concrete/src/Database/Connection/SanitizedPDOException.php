<?php

namespace Concrete\Core\Database\Connection;

use Doctrine\DBAL\Driver\DriverException;
use Doctrine\DBAL\Driver\PDOException as DoctrinePDOException;

/**
 * A PDO driver exception that carries the message, code and SQLSTATE of the original
 * exception but NOT its stack trace nor the original exception itself.
 *
 * The original exception thrown while connecting contains the database password in
 * the arguments of stack frames we can't mark with #[\SensitiveParameter]
 * (Doctrine DBAL 2.x vendor code), so it must never be chained as "previous".
 *
 * It extends Doctrine's PDOException (what Doctrine's own PDOConnection throws) so that code
 * catching that type keeps working, but it doesn't call its constructor, because that one
 * chains the original exception as "previous".
 *
 * @see https://github.com/concretecms/concretecms/issues/13307
 *
 * @phpstan-consistent-constructor
 */
class SanitizedPDOException extends DoctrinePDOException
{
    /**
     * The driver specific error code.
     *
     * @var int|string|null
     */
    private $errorCode;

    /**
     * The SQLSTATE of the driver.
     *
     * @var string|null
     */
    private $sqlState;

    /**
     * @param string $message
     * @param int|string $code
     * @param array|null $errorInfo
     * @param int|string|null $errorCode
     * @param string|null $sqlState
     */
    public function __construct($message = '', $code = 0, $errorInfo = null, $errorCode = null, $sqlState = null)
    {
        // Skip the parent constructor: it requires (and chains) the original exception.
        \PDOException::__construct((string) $message, 0);
        $this->code = $code;
        $this->errorInfo = $errorInfo;
        $this->errorCode = $errorCode;
        $this->sqlState = $sqlState;
    }

    /**
     * Build a sanitized copy of a PDO exception (without the previous exception and its stack trace).
     *
     * @param \PDOException $exception
     *
     * @return static
     */
    public static function fromPDOException(\PDOException $exception)
    {
        if ($exception instanceof DriverException) {
            $errorCode = $exception->getErrorCode();
            $sqlState = $exception->getSQLState();
        } else {
            $errorCode = $exception->errorInfo[1] ?? $exception->getCode();
            $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
        }

        return new static($exception->getMessage(), $exception->getCode(), $exception->errorInfo, $errorCode, $sqlState);
    }

    /**
     * {@inheritdoc}
     */
    public function getErrorCode()
    {
        return $this->errorCode;
    }

    /**
     * {@inheritdoc}
     */
    public function getSQLState()
    {
        return $this->sqlState;
    }
}