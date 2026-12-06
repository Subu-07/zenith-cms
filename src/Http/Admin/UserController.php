<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\Role;
use Zenith\Domain\Users\User;
use Zenith\Domain\Users\UserService;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

#[Prefix('/admin/users', name: 'admin.users.')]
#[Middleware(Authenticate::class)]
final class UserController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly UserService $users,
        private readonly ConfigInterface $config,
    ) {
    }

    #[Get('', name: 'index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::USERS_MANAGE);

        $params = $request->getQueryParams();
        $search = is_string($params['q'] ?? null) ? trim($params['q']) : '';
        $page = max(1, (int) (is_string($params['page'] ?? null) ? $params['page'] : 1));

        $query = User::query()->with('role')->orderBy('name');
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }
        $result = $query->paginate($this->config->int('zenith.users.per_page', 20), $page);

        return $this->respond->page($request, 'Users/Index', [
            'users' => array_map(static fn (User $user): array => $user->summary(), $result->items),
            'pagination' => [
                'page' => $result->currentPage,
                'last_page' => $result->lastPage(),
                'total' => $result->total,
            ],
            'search' => $search,
        ]);
    }

    #[Get('/create', name: 'create')]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::USERS_MANAGE);

        return $this->respond->page($request, 'Users/Form', ['user' => null, ...$this->formOptions()]);
    }

    #[Post('', name: 'store')]
    public function store(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::USERS_MANAGE);

        try {
            $user = $this->users->create(self::userInput($request));
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect('/admin/users', sprintf('%s was added.', $user->name));
    }

    #[Get('/{id:\d+}/edit', name: 'edit')]
    public function edit(ServerRequestInterface $request, int $id): ResponseInterface
    {
        Guard::authorize($request, Permission::USERS_MANAGE);

        return $this->respond->page($request, 'Users/Form', [
            'user' => self::findUser($id)->summary(),
            ...$this->formOptions(),
        ]);
    }

    #[Post('/{id:\d+}', name: 'update')]
    public function update(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $actor = Guard::authorize($request, Permission::USERS_MANAGE);

        try {
            $user = $this->users->update(self::findUser($id), self::userInput($request), $actor);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect('/admin/users', sprintf('%s was updated.', $user->name));
    }

    #[Post('/{id:\d+}/delete', name: 'delete')]
    public function delete(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $actor = Guard::authorize($request, Permission::USERS_MANAGE);
        $user = self::findUser($id);

        try {
            $this->users->delete($user, $actor);
        } catch (ValidationException $e) {
            $message = implode(' ', $e->errors());

            return $this->respond->invalid($e->errors(), 422, $message);
        }

        return $this->respond->redirect('/admin/users', sprintf('%s was deleted.', $user->name));
    }

    /** @return array{roles: list<array{id: int, label: string}>, statuses: list<string>} */
    private function formOptions(): array
    {
        $roles = [];
        foreach (Role::query()->orderBy('id')->get() as $role) {
            $roles[] = ['id' => $role->id, 'label' => $role->label];
        }

        return ['roles' => $roles, 'statuses' => User::STATUSES];
    }

    private static function findUser(int $id): User
    {
        $user = User::with('role')->find($id);
        if (!$user instanceof User) {
            throw HttpException::notFound();
        }

        return $user;
    }

    /** @return array{name: mixed, email: mixed, password: mixed, role_id: mixed, status: mixed} */
    private static function userInput(ServerRequestInterface $request): array
    {
        $input = AdminResponder::input($request);

        return [
            'name' => $input['name'] ?? null,
            'email' => $input['email'] ?? null,
            'password' => $input['password'] ?? null,
            'role_id' => $input['role_id'] ?? null,
            'status' => $input['status'] ?? null,
        ];
    }
}
