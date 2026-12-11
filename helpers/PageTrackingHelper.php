<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Pure, wire()-free decision logic for remembering the last visited frontend page
 * (FrontendLoginRegister::setPageVisitedSession()), which is used for the redirect to the previous
 * page after a successful login.
 *
 * See tests/Unit/PageTrackingHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: PageTrackingHelper.php
 */
class PageTrackingHelper
{
    /**
     * ID of the admin root page in ProcessWire
     */
    public const ADMIN_ROOT_ID = 2;

    /**
     * Templates of pages which should never be remembered as previous page
     */
    public const NOT_TRACKED_TEMPLATES = ['fl_loginpage', 'fl_logoutpage'];

    /**
     * Check if a rendered page should be stored as the previously visited page
     * Only the page that was requested by the visitor counts - not pages rendered inside another
     * page (fe $otherPage->render() in a template), not Ajax requests, not the 404 page, not admin
     * pages and not the login/logout pages. If the page is already stored, nothing has to be written.
     * @param int $renderedPageId - the ID of the page that has been rendered
     * @param int $requestedPageId - the ID of the page that was requested ($page API variable)
     * @param int $rootParentId - the ID of the root parent of the rendered page
     * @param string $templateName - the template name of the rendered page
     * @param bool $isAjax - true for Ajax requests
     * @param int $http404PageId - the ID of the 404 page
     * @param int|null $storedPageId - the page ID which is stored in the session at the moment
     * @return bool
     */
    public static function shouldTrack(
        int $renderedPageId,
        int $requestedPageId,
        int $rootParentId,
        string $templateName,
        bool $isAjax,
        int $http404PageId,
        ?int $storedPageId
    ): bool {
        if ($renderedPageId === 0 || $renderedPageId !== $requestedPageId) {
            return false; // not the requested page (fe a page rendered inside another page)
        }
        if ($isAjax) {
            return false;
        }
        if ($renderedPageId === $http404PageId) {
            return false;
        }
        if ($rootParentId === self::ADMIN_ROOT_ID) {
            return false; // backend page
        }
        if (in_array($templateName, self::NOT_TRACKED_TEMPLATES, true)) {
            return false;
        }
        return $storedPageId !== $renderedPageId; // only write to the session if something changes
    }
}
