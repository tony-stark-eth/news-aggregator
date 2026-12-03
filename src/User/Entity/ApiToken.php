<?php

declare(strict_types=1);

namespace App\User\Entity;

use App\User\ValueObject\IssuedApiToken;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A token for the outgoing feeds (/feeds/*), the MCP server and reader apps. Only the SHA-256 hash is kept; the token
 * itself is shown once, when it is issued. A token for reader apps also keeps its Fever key (see issueForReaderApps()).
 */
#[ORM\Entity]
#[ORM\Table(name: 'api_token')]
#[ORM\Index(name: 'idx_api_token_user', columns: ['user_id'])]
#[ORM\UniqueConstraint(name: 'uniq_api_token_hash', columns: ['token_hash'])]
#[ORM\UniqueConstraint(name: 'uniq_api_token_fever_key', columns: ['fever_key'])]
class ApiToken
{
    public const string PREFIX = 'na_';

    public const int NAME_MAX_LENGTH = 60;

    /**
     * Seconds between two writes of the last use, so a feed reader polling every minute does not write every time.
     */
    public const int LAST_USED_RESOLUTION = 300;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: self::NAME_MAX_LENGTH)]
    private string $name;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column(length: 12)]
    private string $hint;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    /**
     * md5("<email>:<token>"), the `api_key` a Fever client sends; null for tokens not issued for reader apps.
     */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $feverKey = null;

    private function __construct(User $user, string $name, string $token, \DateTimeImmutable $createdAt)
    {
        $this->user = $user;
        $this->name = $name;
        $this->tokenHash = self::hash($token);
        $this->hint = substr($token, 0, 10);
        $this->createdAt = $createdAt;
    }

    /**
     * @throws \InvalidArgumentException when the name is empty or too long
     */
    public static function issue(User $user, string $name, \DateTimeImmutable $createdAt): IssuedApiToken
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('A token needs a name of 1 to %d characters.', self::NAME_MAX_LENGTH));
        }

        $token = self::PREFIX . bin2hex(random_bytes(20));

        return new IssuedApiToken(new self($user, $name, $token, $createdAt), $token);
    }

    /**
     * A token for reader apps: the app asks for a user name (the account's email, exactly as shown) and a password (the
     * token). Fever clients send md5("<user name>:<password>") without changing the case, so that is what is stored.
     */
    public static function issueForReaderApps(User $user, string $name, \DateTimeImmutable $createdAt): IssuedApiToken
    {
        $issued = self::issue($user, $name, $createdAt);
        $issued->apiToken->feverKey = self::feverKey($user->getEmail(), $issued->token);

        return $issued;
    }

    public static function feverKey(string $userName, #[\SensitiveParameter] string $token): string
    {
        return md5($userName . ':' . $token);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Records a use when the last recorded one is older than LAST_USED_RESOLUTION; true when it changed.
     */
    public function recordUse(\DateTimeImmutable $now): bool
    {
        if ($this->lastUsedAt instanceof \DateTimeImmutable
            && $now->getTimestamp() - $this->lastUsedAt->getTimestamp() < self::LAST_USED_RESOLUTION) {
            return false;
        }

        $this->lastUsedAt = $now;

        return true;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    /**
     * The first characters of the token ("na_1a2b3c4"), to tell tokens apart.
     */
    public function getHint(): string
    {
        return $this->hint;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function getFeverKey(): ?string
    {
        return $this->feverKey;
    }
}
