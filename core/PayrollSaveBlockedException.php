<?php

/**
 * Payroll save stopped because of fixable maintenance gaps (GL, employee code, etc.).
 * Carries a short user-facing summary plus every detail line for a modal/list UI.
 *
 * Note: Avoids PHP 8.0 constructor property promotion so PHP 7.x app servers do not white-screen.
 */
class PayrollSaveBlockedException extends Exception
{
    /** @var string */
    private $userSummary;

    /** @var list<string> */
    private $detailLines;

    /**
     * @param list<string> $detailLines
     */
    public function __construct($userSummary, array $detailLines, $code = 0, $previous = null)
    {
        $this->userSummary = (string) $userSummary;
        $this->detailLines = $detailLines;
        parent::__construct($this->userSummary, (int) $code, $previous);
    }

    /**
     * @return string
     */
    public function getUserSummary()
    {
        return $this->userSummary;
    }

    /**
     * @return list<string>
     */
    public function getDetailLines()
    {
        return $this->detailLines;
    }
}
