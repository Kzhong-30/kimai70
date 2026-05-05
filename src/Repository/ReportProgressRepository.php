<?php

namespace App\Repository;

use App\Entity\ReportProgress;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReportProgress>
 */
class ReportProgressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReportProgress::class);
    }

    public function save(ReportProgress $progress): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($progress);
        $entityManager->flush();
    }

    public function findByJobId(string $jobId): ?ReportProgress
    {
        return $this->findOneBy(['jobId' => $jobId]);
    }

    /**
     * @return ReportProgress[]
     */
    public function findByUser(User $user, int $limit = 10): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return ReportProgress[]
     */
    public function findPending(): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :status')
            ->setParameter('status', ReportProgress::STATUS_PENDING)
            ->orderBy('r.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return ReportProgress[]
     */
    public function findExpired(): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.expiresAt IS NOT NULL')
            ->andWhere('r.expiresAt < :now')
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->getResult();
    }

    public function delete(ReportProgress $progress): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->remove($progress);
        $entityManager->flush();
    }
}
