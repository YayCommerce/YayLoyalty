## Later

### R-33 Export balances for stores above 50,000 customers
- status: todo
- size: M
- editions: free, pro
- from: BL-20
- why: BL-20 (deferred from P-8): Tools › Export balances fails above 50,000 customers because the export fetches every match in one capped request
- acceptance: A store with more than 50,000 customers downloads one CSV holding every customer's balance from Tools; a store with none gets a CSV with only the header

### R-34 Free product reward picker lists only products the reward can give
- status: todo
- size: S
- editions: pro
- from: BL-37
- why: BL-37 (deferred from R-7): the picker offers variable, grouped and external products that Save then refuses
- acceptance: Choosing a free product reward offers only the product types Save accepts, so Save never refuses a pick; a reward saved before keeps its product
