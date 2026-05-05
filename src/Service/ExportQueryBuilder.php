<?php

namespace App\Service;

use App\Entity\Activity;
use App\Entity\Customer;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\Team;
use App\Entity\User;
use App\Repository\ActivityRepository;
use App\Repository\CustomerRepository;
use App\Repository\ProjectRepository;
use App\Repository\Query\ExportQuery;
use App\Repository\TagRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Utils\SearchTerm;
use Psr\Log\LoggerInterface;

class ExportQueryBuilder
{
    public function __construct(
        private readonly CustomerRepository $customerRepository,
        private readonly ProjectRepository $projectRepository,
        private readonly ActivityRepository $activityRepository,
        private readonly TagRepository $tagRepository,
        private readonly UserRepository $userRepository,
        private readonly TeamRepository $teamRepository,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Build ExportQuery from array parameters
     *
     * @param array $params
     * @param User $currentUser
     * @return ExportQuery
     */
    public function buildFromArray(array $params, User $currentUser): ExportQuery
    {
        $query = new ExportQuery();
        $query->setCurrentUser($currentUser);

        $this->applyDateRange($query, $params);
        $this->applyCustomers($query, $params);
        $this->applyProjects($query, $params);
        $this->applyActivities($query, $params);
        $this->applyTags($query, $params);
        $this->applyUsers($query, $params);
        $this->applyTeams($query, $params);
        $this->applyBillable($query, $params);
        $this->applyExported($query, $params);
        $this->applyState($query, $params);
        $this->applySearchTerm($query, $params);
        $this->applyRenderer($query, $params);
        $this->applyMarkAsExported($query, $params);

        return $query;
    }

    private function applyDateRange(ExportQuery $query, array $params): void
    {
        if (isset($params['begin']) && $params['begin'] !== null && $params['begin'] !== '') {
            try {
                if (is_string($params['begin'])) {
                    $begin = new \DateTime($params['begin']);
                } else {
                    $begin = $params['begin'];
                }
                $begin->setTime(0, 0, 0);
                $query->setBegin($begin);
            } catch (\Exception $e) {
                $this->logger->warning('Invalid begin date: ' . $e->getMessage());
            }
        }

        if (isset($params['end']) && $params['end'] !== null && $params['end'] !== '') {
            try {
                if (is_string($params['end'])) {
                    $end = new \DateTime($params['end']);
                } else {
                    $end = $params['end'];
                }
                $end->setTime(23, 59, 59);
                $query->setEnd($end);
            } catch (\Exception $e) {
                $this->logger->warning('Invalid end date: ' . $e->getMessage());
            }
        }

        if (isset($params['daterange'])) {
            if (is_array($params['daterange'])) {
                if (isset($params['daterange']['begin'])) {
                    try {
                        $begin = new \DateTime($params['daterange']['begin']);
                        $begin->setTime(0, 0, 0);
                        $query->setBegin($begin);
                    } catch (\Exception $e) {
                        $this->logger->warning('Invalid daterange begin: ' . $e->getMessage());
                    }
                }
                if (isset($params['daterange']['end'])) {
                    try {
                        $end = new \DateTime($params['daterange']['end']);
                        $end->setTime(23, 59, 59);
                        $query->setEnd($end);
                    } catch (\Exception $e) {
                        $this->logger->warning('Invalid daterange end: ' . $e->getMessage());
                    }
                }
            }
        }
    }

    private function applyCustomers(ExportQuery $query, array $params): void
    {
        if (isset($params['customers']) && is_array($params['customers'])) {
            $customers = [];
            foreach ($params['customers'] as $customerId) {
                if (is_numeric($customerId)) {
                    $customer = $this->customerRepository->find((int) $customerId);
                    if ($customer instanceof Customer) {
                        $customers[] = $customer;
                    }
                } elseif ($customerId instanceof Customer) {
                    $customers[] = $customerId;
                }
            }
            if (!empty($customers)) {
                $query->setCustomers($customers);
            }
        }
    }

    private function applyProjects(ExportQuery $query, array $params): void
    {
        if (isset($params['projects']) && is_array($params['projects'])) {
            $projects = [];
            foreach ($params['projects'] as $projectId) {
                if (is_numeric($projectId)) {
                    $project = $this->projectRepository->find((int) $projectId);
                    if ($project instanceof Project) {
                        $projects[] = $project;
                    }
                } elseif ($projectId instanceof Project) {
                    $projects[] = $projectId;
                }
            }
            if (!empty($projects)) {
                $query->setProjects($projects);
            }
        }
    }

    private function applyActivities(ExportQuery $query, array $params): void
    {
        if (isset($params['activities']) && is_array($params['activities'])) {
            $activities = [];
            foreach ($params['activities'] as $activityId) {
                if (is_numeric($activityId)) {
                    $activity = $this->activityRepository->find((int) $activityId);
                    if ($activity instanceof Activity) {
                        $activities[] = $activity;
                    }
                } elseif ($activityId instanceof Activity) {
                    $activities[] = $activityId;
                }
            }
            if (!empty($activities)) {
                $query->setActivities($activities);
            }
        }
    }

    private function applyTags(ExportQuery $query, array $params): void
    {
        if (isset($params['tags']) && is_array($params['tags'])) {
            foreach ($params['tags'] as $tagValue) {
                if (is_numeric($tagValue)) {
                    $tag = $this->tagRepository->find((int) $tagValue);
                    if ($tag instanceof Tag) {
                        $query->addTag($tag);
                    }
                } elseif ($tagValue instanceof Tag) {
                    $query->addTag($tagValue);
                } elseif (is_string($tagValue)) {
                    $tag = $this->tagRepository->findOneBy(['name' => $tagValue]);
                    if ($tag instanceof Tag) {
                        $query->addTag($tag);
                    }
                }
            }
        }
    }

    private function applyUsers(ExportQuery $query, array $params): void
    {
        if (isset($params['users']) && is_array($params['users'])) {
            foreach ($params['users'] as $userId) {
                if (is_numeric($userId)) {
                    $user = $this->userRepository->find((int) $userId);
                    if ($user instanceof User) {
                        $query->addUser($user);
                    }
                } elseif ($userId instanceof User) {
                    $query->addUser($userId);
                }
            }
        }

        if (isset($params['user']) && $params['user'] !== null) {
            if (is_numeric($params['user'])) {
                $user = $this->userRepository->find((int) $params['user']);
                if ($user instanceof User) {
                    $query->setUser($user);
                }
            } elseif ($params['user'] instanceof User) {
                $query->setUser($params['user']);
            }
        }
    }

    private function applyTeams(ExportQuery $query, array $params): void
    {
        if (isset($params['teams']) && is_array($params['teams'])) {
            foreach ($params['teams'] as $teamId) {
                if (is_numeric($teamId)) {
                    $team = $this->teamRepository->find((int) $teamId);
                    if ($team instanceof Team) {
                        $query->addTeam($team);
                    }
                } elseif ($teamId instanceof Team) {
                    $query->addTeam($teamId);
                }
            }
        }
    }

    private function applyBillable(ExportQuery $query, array $params): void
    {
        if (isset($params['billable'])) {
            $billable = $params['billable'];
            if (is_string($billable)) {
                $billable = filter_var($billable, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            }
            if (is_bool($billable) || $billable === null) {
                $query->setBillable($billable);
            }
        }
    }

    private function applyExported(ExportQuery $query, array $params): void
    {
        if (isset($params['exported'])) {
            $exported = (int) $params['exported'];
            $validStates = [
                ExportQuery::STATE_ALL,
                ExportQuery::STATE_EXPORTED,
                ExportQuery::STATE_NOT_EXPORTED,
            ];
            if (in_array($exported, $validStates, true)) {
                try {
                    $query->setExported($exported);
                } catch (\InvalidArgumentException $e) {
                    $this->logger->warning('Invalid exported state: ' . $e->getMessage());
                }
            }
        }
    }

    private function applyState(ExportQuery $query, array $params): void
    {
        if (isset($params['state'])) {
            $state = (int) $params['state'];
            $validStates = [
                ExportQuery::STATE_ALL,
                ExportQuery::STATE_RUNNING,
                ExportQuery::STATE_STOPPED,
            ];
            if (in_array($state, $validStates, true)) {
                $query->setState($state);
            }
        }
    }

    private function applySearchTerm(ExportQuery $query, array $params): void
    {
        if (isset($params['searchTerm']) && is_string($params['searchTerm']) && trim($params['searchTerm']) !== '') {
            $searchTerm = new SearchTerm(trim($params['searchTerm']));
            $query->setSearchTerm($searchTerm);
        }
    }

    private function applyRenderer(ExportQuery $query, array $params): void
    {
        if (isset($params['renderer']) && is_string($params['renderer'])) {
            $query->setRenderer($params['renderer']);
        }
    }

    private function applyMarkAsExported(ExportQuery $query, array $params): void
    {
        if (isset($params['markAsExported'])) {
            $markAsExported = $params['markAsExported'];
            if (is_string($markAsExported)) {
                $markAsExported = filter_var($markAsExported, FILTER_VALIDATE_BOOLEAN);
            }
            $query->setMarkAsExported((bool) $markAsExported);
        }
    }
}
