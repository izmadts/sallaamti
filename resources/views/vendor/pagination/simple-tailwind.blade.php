@if ($paginator->hasPages())
 <nav role="navigation" aria-label="{{ __('db.Pagination Navigation') }}" class="flex gap-2 items-center justify-between">

 @if ($paginator->onFirstPage())
 <span class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-600 bg-white border border-gray-300 cursor-not-allowed leading-5 rounded-md">
 {!! __('db.« Previous') !!}
 </span>
 @else
 <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-800 bg-white border border-gray-300 leading-5 rounded-md hover:text-gray-700 focus:outline-none focus:ring ring-gray-300 focus:border-blue-300 active:bg-gray-100 active:text-gray-800 transition ease-in-out duration-150 hover:bg-gray-100">
 {!! __('db.« Previous') !!}
 </a>
 @endif

 @if ($paginator->hasMorePages())
 <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-800 bg-white border border-gray-300 leading-5 rounded-md hover:text-gray-700 focus:outline-none focus:ring ring-gray-300 focus:border-blue-300 active:bg-gray-100 active:text-gray-800 transition ease-in-out duration-150 hover:bg-gray-100">
 {!! __('db.Next »') !!}
 </a>
 @else
 <span class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-600 bg-white border border-gray-300 cursor-not-allowed leading-5 rounded-md">
 {!! __('db.Next »') !!}
 </span>
 @endif

 </nav>
@endif
