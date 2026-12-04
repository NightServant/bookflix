<?php

namespace Tests\Support;

use App\Livewire\Concerns\AdminTable;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A bare Livewire component over User that uses AdminTable the way an admin page does: a search on the name, a role filter, two sortable
 * columns and a default sort. tests/Feature/Admin/AdminTableTraitTest.php drives it.
 */
class AdminTableProbe extends Component
{
    use AdminTable;

    #[Url]
    public string $role = '';

    protected function sortable(): array
    {
        return ['name', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filterProperties(): array
    {
        return ['role'];
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function rows(): LengthAwarePaginator
    {
        return $this->paginated($this->ordered(User::query()
            ->when($this->like(), fn ($query, string $like) => $query->where('name', 'ilike', $like))
            ->when($this->choice($this->role, ['admin', 'reader'], '') === 'admin', fn ($query) => $query->where('is_admin', true))));
    }

    public function render(): string
    {
        return '<ul>@foreach ($this->rows() as $row)<li>{{ $row->name }}</li>@endforeach</ul>';
    }
}
