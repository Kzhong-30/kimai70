<?php

namespace App\Service;

use App\Controller\AbstractController;
use App\Entity\User;
use App\Export\Spreadsheet\Writer\BinaryFileResponseWriter;
use App\Export\Spreadsheet\Writer\XlsxWriter;
use PhpOffice\PhpSpreadsheet\Reader\Html;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController as BaseController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

class ReportingExportService
{
    private array $reportConfigs = [];

    public function __construct(
        private readonly RouterInterface $router,
        private readonly ContainerInterface $controllerLocator
    ) {
        $this->initReportConfigs();
    }

    private function initReportConfigs(): void
    {
        $this->reportConfigs = [
            'user_month' => [
                'route' => 'report_user_month_export',
                'template' => 'reporting/report_by_user_data.html.twig',
                'filename' => 'kimai-export-user-monthly',
                'controller' => 'App\Controller\Reporting\UserMonthController',
            ],
            'user_week' => [
                'route' => 'report_user_week_export',
                'template' => 'reporting/report_by_user_data.html.twig',
                'filename' => 'kimai-export-user-weekly',
                'controller' => 'App\Controller\Reporting\UserWeekController',
            ],
            'user_year' => [
                'route' => 'report_user_year_export',
                'template' => 'reporting/report_by_user_year.html.twig',
                'filename' => 'kimai-export-user-yearly',
                'controller' => 'App\Controller\Reporting\UserYearController',
            ],
            'report_users_month' => [
                'route' => 'report_monthly_users_export',
                'template' => 'reporting/report_user_list_export.html.twig',
                'filename' => 'kimai-export-users-monthly',
                'controller' => 'App\Controller\Reporting\ReportUsersMonthController',
            ],
            'report_users_week' => [
                'route' => 'report_weekly_users_export',
                'template' => 'reporting/report_user_list_export.html.twig',
                'filename' => 'kimai-export-users-weekly',
                'controller' => 'App\Controller\Reporting\ReportUsersWeekController',
            ],
            'report_users_year' => [
                'route' => 'report_yearly_users_export',
                'template' => 'reporting/report_user_list_monthly_export.html.twig',
                'filename' => 'kimai-export-users-yearly',
                'controller' => 'App\Controller\Reporting\ReportUsersYearController',
            ],
            'project_details' => [
                'route' => 'report_project_details_export',
                'template' => 'reporting/project_list_export.html.twig',
                'filename' => 'kimai-export-project-details',
                'controller' => 'App\Controller\Reporting\ProjectDetailsController',
            ],
            'project_view' => [
                'route' => 'report_project_view_export',
                'template' => 'reporting/project_list_export.html.twig',
                'filename' => 'kimai-export-project-view',
                'controller' => 'App\Controller\Reporting\ProjectViewController',
            ],
            'project_date_range' => [
                'route' => 'report_project_daterange_export',
                'template' => 'reporting/project_list_export.html.twig',
                'filename' => 'kimai-export-project-daterange',
                'controller' => 'App\Controller\Reporting\ProjectDateRangeController',
            ],
            'project_inactive' => [
                'route' => 'report_project_inactive_export',
                'template' => 'reporting/project_list_export.html.twig',
                'filename' => 'kimai-export-project-inactive',
                'controller' => 'App\Controller\Reporting\ProjectInactiveController',
            ],
            'customer_monthly_projects' => [
                'route' => 'report_customer_monthly_projects_export',
                'template' => 'reporting/project_list_export.html.twig',
                'filename' => 'kimai-export-customer-monthly',
                'controller' => 'App\Controller\Reporting\CustomerMonthlyProjectsController',
            ],
        ];
    }

    public function getAvailableReportTypes(): array
    {
        return array_keys($this->reportConfigs);
    }

    public function getReportConfig(string $reportType): ?array
    {
        return $this->reportConfigs[$reportType] ?? null;
    }

    public function generateExcelFromHtml(string $htmlContent, string $filename): Response
    {
        $reader = new Html();
        $spreadsheet = $reader->loadFromString($htmlContent);

        $writer = new BinaryFileResponseWriter(new XlsxWriter(), $filename);

        return $writer->getFileResponse($spreadsheet);
    }

    public function getExportRoute(string $reportType): ?string
    {
        $config = $this->getReportConfig($reportType);

        return $config['route'] ?? null;
    }

    public function getExportFilename(string $reportType): string
    {
        $config = $this->getReportConfig($reportType);

        return $config['filename'] ?? 'kimai-export-report';
    }

    public function isSupportedReportType(string $reportType): bool
    {
        return isset($this->reportConfigs[$reportType]);
    }
}
