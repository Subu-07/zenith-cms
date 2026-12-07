<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use Zenith\Domain\Exception\ValidationException;
use ZiraPHP\Orm\Connection;

/** Categories and tags, and which posts they belong to. */
final class TermService
{
    private const PIVOT = 'post_terms';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array{name?: mixed, slug?: mixed, description?: mixed} $data
     * @throws ValidationException
     */
    public function create(string $taxonomy, array $data): Term
    {
        if (!in_array($taxonomy, Term::TAXONOMIES, true)) {
            throw new ValidationException(['taxonomy' => 'Choose categories or tags.']);
        }
        $term = new Term();
        $term->forceFill(['taxonomy' => $taxonomy, ...$this->validate($taxonomy, $data, null)]);
        $term->save();

        return $term;
    }

    /**
     * @param array{name?: mixed, slug?: mixed, description?: mixed} $data
     * @throws ValidationException
     */
    public function update(Term $term, array $data): Term
    {
        $term->forceFill($this->validate($term->taxonomy, $data, $term));
        $term->save();

        return $term;
    }

    /** Posts keep existing; only the link to this term goes. */
    public function delete(Term $term): void
    {
        $term->delete();
    }

    /**
     * Replace a post's categories and tags. Categories must exist; tags are
     * created from their names when they do not.
     *
     * @param list<int> $categoryIds
     * @param list<string> $tagNames
     */
    public function sync(Post $post, array $categoryIds, array $tagNames): void
    {
        $ids = [];
        if ($categoryIds !== []) {
            foreach (Term::query()->where('taxonomy', Term::CATEGORY)->whereIn('id', array_values(array_unique($categoryIds)))->get() as $category) {
                $ids[] = $category->id;
            }
        }
        foreach ($tagNames as $name) {
            $name = trim($name);
            if ($name === '' || mb_strlen($name) > 100) {
                continue;
            }
            $ids[] = $this->findOrCreateTag($name)->id;
        }
        $ids = array_values(array_unique($ids));

        $this->connection->transaction(function (Connection $db) use ($post, $ids): void {
            $db->table(self::PIVOT)->where('post_id', $post->id)->delete();
            if ($ids !== []) {
                $db->table(self::PIVOT)->insert(array_map(
                    static fn (int $id): array => ['post_id' => $post->id, 'term_id' => $id],
                    $ids,
                ));
            }
        });
    }

    /**
     * Terms of many posts at once, grouped by post and taxonomy.
     *
     * @param list<int> $postIds
     * @return array<int, array{category: list<Term>, tag: list<Term>}>
     */
    public function termsFor(array $postIds): array
    {
        $result = [];
        foreach ($postIds as $id) {
            $result[$id] = [Term::CATEGORY => [], Term::TAG => []];
        }
        if ($postIds === []) {
            return $result;
        }

        $links = $this->connection->table(self::PIVOT)->whereIn('post_id', $postIds)->get();
        $termIds = array_values(array_unique(array_map(static fn (array $row): int => (int) $row['term_id'], $links)));
        if ($termIds === []) {
            return $result;
        }

        $terms = [];
        foreach (Term::query()->whereIn('id', $termIds)->orderBy('name')->get() as $term) {
            $terms[$term->id] = $term;
        }
        foreach ($terms as $term) {
            foreach ($links as $link) {
                if ((int) $link['term_id'] === $term->id && isset($result[(int) $link['post_id']])) {
                    $result[(int) $link['post_id']][$term->taxonomy === Term::TAG ? Term::TAG : Term::CATEGORY][] = $term;
                }
            }
        }

        return $result;
    }

    /** @return array{category: list<Term>, tag: list<Term>} */
    public function termsOf(Post $post): array
    {
        return $this->termsFor([$post->id])[$post->id];
    }

    /** @return list<int> Ids of the posts that have this term. */
    public function postIdsWith(Term $term): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['post_id'],
            $this->connection->table(self::PIVOT)->where('term_id', $term->id)->get(),
        );
    }

    /** @return array<int, int> term id => number of posts visible on the site */
    public function publishedCounts(): array
    {
        $counts = [];
        $rows = $this->connection->table(self::PIVOT)
            ->join('posts', 'posts.id', '=', self::PIVOT . '.post_id')
            ->where('posts.status', Post::STATUS_PUBLISHED)
            ->where('posts.published_at', '<=', Post::now()->format('Y-m-d H:i:s'))
            ->select(self::PIVOT . '.term_id')->selectRaw('count(*) as total')
            ->groupBy(self::PIVOT . '.term_id')
            ->get();
        foreach ($rows as $row) {
            $counts[(int) $row['term_id']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @return array<int, int> term id => number of posts */
    public function counts(): array
    {
        $counts = [];
        $rows = $this->connection->table(self::PIVOT)->select('term_id')->selectRaw('count(*) as total')->groupBy('term_id')->get();
        foreach ($rows as $row) {
            $counts[(int) $row['term_id']] = (int) $row['total'];
        }

        return $counts;
    }

    private function findOrCreateTag(string $name): Term
    {
        $slug = Slugger::slugify($name);
        if ($slug === '') {
            $slug = substr(hash('sha256', $name), 0, 12);
        }
        $existing = Term::findBySlug(Term::TAG, $slug);
        if ($existing !== null) {
            return $existing;
        }
        $term = new Term();
        $term->forceFill(['taxonomy' => Term::TAG, 'name' => $name, 'slug' => $slug]);
        $term->save();

        return $term;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{name: string, slug: string, description: string|null}
     * @throws ValidationException
     */
    private function validate(string $taxonomy, array $data, ?Term $existing): array
    {
        $errors = [];
        $name = trim(is_scalar($data['name'] ?? null) ? (string) $data['name'] : '');
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters.';
        }

        $slug = trim(is_scalar($data['slug'] ?? null) ? (string) $data['slug'] : '');
        $slug = $slug === '' ? Slugger::slugify($name) : strtolower($slug);
        if (!Slugger::isValid($slug) || strlen($slug) > 120) {
            $errors['slug'] = 'Use lowercase letters, digits and hyphens.';
        } else {
            $other = Term::findBySlug($taxonomy, $slug);
            if ($other !== null && $other->id !== $existing?->id) {
                $errors['slug'] = 'Another ' . $taxonomy . ' already uses this slug.';
            }
        }

        $description = trim(is_scalar($data['description'] ?? null) ? (string) $data['description'] : '');

        ValidationException::throwIfAny($errors);

        return ['name' => $name, 'slug' => $slug, 'description' => $description === '' ? null : mb_substr($description, 0, 1000)];
    }
}
