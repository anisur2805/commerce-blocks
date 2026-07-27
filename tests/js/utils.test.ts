import { sprintf, debounce, buildParams, pageItems } from '../../src/product-grid/utils';

describe('sprintf', () => {
  test('replaces %d and %s with arguments', () => {
    expect(sprintf('%d %s', 42, 'hello')).toBe('42 hello');
  });

  test('handles missing arguments as empty string', () => {
    expect(sprintf('%d %s', 42)).toBe('42 ');
    expect(sprintf('%d %s')).toBe(' ');
    expect(sprintf('%d %s %d')).toBe('  ');
  });

  test('does not replace unrelated characters', () => {
    expect(sprintf('%%d %%s', 5, 'x')).toBe('%5 %x');
    expect(sprintf('%%%%', 1)).toBe('%%%%');
  });
});

describe('debounce', () => {
  let fn: jest.Mock;
  let debounced: ReturnType<typeof debounce>;

  beforeEach(() => {
    jest.useFakeTimers();
    fn = jest.fn();
    debounced = debounce(fn, 100);
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  test('calls function once after wait', () => {
    debounced('arg');
    expect(fn).not.toHaveBeenCalled();
    jest.advanceTimersByTime(100);
    expect(fn).toHaveBeenCalledTimes(1);
    expect(fn).toHaveBeenCalledWith('arg');
  });

  test('cancelling prevents execution', () => {
    debounced('arg');
    debounced.cancel();
    jest.advanceTimersByTime(100);
    expect(fn).not.toHaveBeenCalled();
  });

  test('rapid calls coalesce to last call', () => {
    debounced('first');
    debounced('second');
    debounced('third');
    jest.advanceTimersByTime(100);
    expect(fn).toHaveBeenCalledTimes(1);
    expect(fn).toHaveBeenCalledWith('third');
  });
});

describe('buildParams', () => {
  const baseQuery = {
    queryType: 'recent',
    orderBy: 'date',
    order: 'DESC',
    categories: [1, 2],
    tags: [3],
    include: [4, 5],
    exclude: [6],
    excludeOutOfStock: false,
  };
  const baseRender = {
    display: { columns: 3 },
    badges: { sale: true },
    hover: { overlay: true },
  };
  const baseFilters: any = {};

  test('includes base params', () => {
    const params = buildParams(baseQuery, baseRender, baseFilters, 2, 10, 'list');
    expect(params).toMatchObject({
      page: '2',
      perPage: '10',
      queryType: 'recent',
      orderby: 'date',
      order: 'DESC',
      layout: 'list',
      display: '{"columns":3}',
      badges: '{"sale":true}',
      hover: '{"overlay":true}',
    });
  });

  test('joins array values', () => {
    const params = buildParams(baseQuery, baseRender, baseFilters, 1, 10, 'grid');
    expect(params.categories).toBe('1,2');
    expect(params.tags).toBe('3');
    expect(params.include).toBe('4,5');
    expect(params.exclude).toBe('6');
  });

  test('adds inStock when excludeOutOfStock true', () => {
    const query = { ...baseQuery, excludeOutOfStock: true };
    const params = buildParams(query, baseRender, baseFilters, 1, 10, 'grid');
    expect(params.inStock).toBe('1');
  });

  test('live filters override block values', () => {
    const filters = { categories: '7,8', tags: '9', onSale: '1', minPrice: '10', maxPrice: '20', search: 'hello' };
    const params = buildParams(baseQuery, baseRender, filters, 1, 10, 'grid');
    expect(params.categories).toBe('7,8');
    expect(params.tags).toBe('9');
    expect(params.onSale).toBe('1');
    expect(params.minPrice).toBe('10');
    expect(params.maxPrice).toBe('20');
    expect(params.search).toBe('hello');
    // ensure block values are overridden
    expect(params.categories).not.toBe('1,2');
  });

  test('empty live filters leave block values intact', () => {
    const filters = { categories: '', tags: '', onSale: '', minPrice: '', maxPrice: '', search: '' };
    const params = buildParams(baseQuery, baseRender, filters, 1, 10, 'grid');
    expect(params.categories).toBe('1,2');
    expect(params.tags).toBe('3');
    expect(params.include).toBe('4,5');
    expect(params.exclude).toBe('6');
    expect(params.onSale).toBeUndefined();
    expect(params.minPrice).toBeUndefined();
    expect(params.maxPrice).toBeUndefined();
    expect(params.search).toBeUndefined();
  });
});

describe('pageItems', () => {
  test('returns first and last always', () => {
    expect(pageItems(1, 5)).toEqual([1, 2, 'dots', 5]);
    expect(pageItems(3, 5)).toEqual([1, 2, 3, 4, 5]);
  });

  test('window around current', () => {
    expect(pageItems(1, 10)).toEqual([1, 2, 'dots', 10]);
    expect(pageItems(2, 10)).toEqual([1, 2, 3, 'dots', 10]);
    expect(pageItems(9, 10)).toEqual([1, 'dots', 8, 9, 10]);
    expect(pageItems(10, 10)).toEqual([1, 'dots', 9, 10]);
  });

  test('single page', () => {
    expect(pageItems(1, 1)).toEqual([1]);
  });

  test('two pages', () => {
    expect(pageItems(1, 2)).toEqual([1, 2]);
    expect(pageItems(2, 2)).toEqual([1, 2]);
  });

  test('no dots when within window of edges', () => {
    expect(pageItems(1, 3)).toEqual([1, 2, 3]);
    expect(pageItems(2, 3)).toEqual([1, 2, 3]);
    expect(pageItems(3, 3)).toEqual([1, 2, 3]);
  });
});